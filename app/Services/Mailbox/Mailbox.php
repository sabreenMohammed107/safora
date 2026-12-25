<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientUser;
use App\Models\MailAttachment;
use App\Models\MailMessage;
use App\Models\MailParticipant;
use App\Models\MailRecipient;
use App\Models\MailThread;
use App\Services\AuditLogger;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends, replies and forwards mailbox messages, and keeps each person's own folder state.
 *
 * Privacy rule: a thread never holds the people of two client companies. A send whose recipients span
 * several companies (or agencies) becomes one thread per company, each with the sender's side (admins, or
 * the sending agent's team) and only the To / CC labels that concern it — like BCC.
 */
class Mailbox
{
    /** @var array<string, list<string>> Resolved partition keys of each token of the current send. */
    private array $recipientKeys = [];

    public function __construct(
        private readonly RecipientDirectory $directory,
        private readonly Notifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<string>  $toTokens
     * @param  list<string>  $ccTokens
     * @param  list<UploadedFile>  $files
     * @return Collection<int, MailThread>
     */
    public function send(Model $sender, array $toTokens, array $ccTokens, string $subject, string $body, bool $important = false, array $files = [], ?MailMessage $forwardOf = null): Collection
    {
        $to = $this->directory->resolve($sender, $toTokens);
        $cc = $this->directory->resolve($sender, $ccTokens);

        /** @var array<string, array{person: Model, kind: string, keys: list<string>}> $people */
        $people = [];

        foreach ([['cc', $cc], ['to', $to]] as [$kind, $recipients]) {
            foreach ($recipients as $recipient) {
                foreach ($recipient->people as $person) {
                    $key = MailPeople::key($person);
                    $people[$key] = [
                        'person' => $person,
                        'kind' => $kind === 'to' || ($people[$key]['kind'] ?? null) === 'to' ? 'to' : 'cc',
                        'keys' => $this->personKeys($person, $sender),
                    ];
                }
            }
        }

        if ($people === []) {
            throw ValidationException::withMessages(['to' => __('mailbox.errors.no_recipients')]);
        }

        $partitions = $this->partition($people, [...$to, ...$cc]);
        $stored = [];

        try {
            $threads = DB::transaction(function () use ($partitions, $sender, $to, $cc, $subject, $body, $important, $files, $forwardOf, &$stored): Collection {
                $threads = collect();

                foreach ($partitions as $partition => $members) {
                    $thread = MailThread::create([
                        'subject' => $subject,
                        'client_id' => str_starts_with($partition, 'client:') ? (int) substr($partition, 7) : null,
                        'last_message_at' => now(),
                    ]);

                    $message = $this->createMessage($thread, $sender, $body, $important, [
                        'to_label' => $this->labels($to, $partition),
                        'cc_label' => $this->labels($cc, $partition) ?: null,
                        'forwarded_from_id' => $forwardOf?->getKey(),
                    ], $members, $files, $stored);

                    if ($forwardOf !== null) {
                        $this->copyAttachments($forwardOf, $message, $stored);
                    }

                    $threads->push($thread->setRelation('latest', $message));
                }

                return $threads;
            });
        } catch (Throwable $exception) {
            Storage::disk(MailAttachment::DISK)->delete($stored);

            throw $exception;
        }

        foreach ($threads as $thread) {
            $this->delivered($thread->getRelation('latest'), $sender);
        }

        $this->audit->record('mail_sent', null, ['subject' => $subject, 'threads' => $threads->count(), 'recipients' => count($people)]);

        return $threads;
    }

    /**
     * Reply to the last message of a thread: to its sender (or, on my own last message, its "to"), or to
     * everyone on it. Only people already on the thread and still active are reached.
     *
     * @param  list<UploadedFile>  $files
     */
    public function reply(MailThread $thread, Model $sender, string $body, bool $all = false, bool $important = false, array $files = []): MailMessage
    {
        $last = $thread->messages()->with(['sender', 'recipients.recipient'])->get()->last();

        /** @var array<string, array{person: Model, kind: string}> $people */
        $people = [];
        $add = function (?Model $person, string $kind) use (&$people, $sender): void {
            if ($person === null || MailPeople::key($person) === MailPeople::key($sender) || ! MailPeople::canUse($person)) {
                return;
            }

            $key = MailPeople::key($person);
            $people[$key] = ['person' => $person, 'kind' => ($people[$key]['kind'] ?? null) === 'to' ? 'to' : $kind];
        };

        if ($last->isFrom($sender)) {
            foreach ($last->recipients as $recipient) {
                if ($all || $recipient->kind === 'to') {
                    $add($recipient->recipient, $recipient->kind);
                }
            }
        } else {
            $add($last->sender, 'to');

            if ($all) {
                foreach ($last->recipients as $recipient) {
                    $add($recipient->recipient, $recipient->kind);
                }
            }
        }

        if ($people === []) {
            throw ValidationException::withMessages(['body' => __('mailbox.errors.no_reply_recipients')]);
        }

        $label = fn (string $kind): array => array_values(array_map(
            fn (array $entry): array => $this->directory->personLabel($entry['person']),
            array_filter($people, fn (array $entry): bool => $entry['kind'] === $kind),
        ));

        $stored = [];

        try {
            $message = DB::transaction(function () use ($thread, $sender, $body, $important, $people, $files, $label, &$stored): MailMessage {
                $thread->forceFill(['last_message_at' => now()])->save();

                return $this->createMessage($thread, $sender, $body, $important, [
                    'to_label' => $label('to'),
                    'cc_label' => $label('cc') ?: null,
                ], $people, $files, $stored);
            });
        } catch (Throwable $exception) {
            Storage::disk(MailAttachment::DISK)->delete($stored);

            throw $exception;
        }

        $this->delivered($message, $sender);

        return $message;
    }

    /**
     * Forward one message as a new thread: the note, then the quoted original; its files are copied.
     *
     * @param  list<string>  $toTokens
     * @param  list<string>  $ccTokens
     * @param  list<UploadedFile>  $files
     * @return Collection<int, MailThread>
     */
    public function forward(MailMessage $original, Model $sender, array $toTokens, array $ccTokens, string $note, bool $important = false, array $files = []): Collection
    {
        $original->loadMissing(['thread', 'sender']);

        $quoted = __('mailbox.forward.header', [
            'from' => MailPeople::name($original->sender),
            'date' => $original->created_at->format('Y-m-d H:i'),
            'subject' => $original->thread->subject,
        ]);

        $body = trim($note."\n\n".$quoted."\n\n".$original->body);

        return $this->send($sender, $toTokens, $ccTokens, $this->forwardSubject($original->thread->subject), $body, $important, $files, $original);
    }

    public function forwardSubject(string $subject): string
    {
        return str_starts_with($subject, 'Fwd: ') ? $subject : mb_substr('Fwd: '.$subject, 0, 255);
    }

    /**
     * The person's copy of the thread, or null when they are not on it.
     */
    public function participant(MailThread $thread, Model $person): ?MailParticipant
    {
        return $thread->participants()->of($person)->first();
    }

    /**
     * Opening a thread reads it: the copy is no longer unread and the person's receipts are stamped.
     */
    public function markRead(MailParticipant $participant): void
    {
        if ($participant->unread) {
            $participant->forceFill(['unread' => false])->save();
        }

        MailRecipient::query()
            ->whereIn('message_id', MailMessage::query()->where('thread_id', $participant->thread_id)->select('id'))
            ->where('recipient_type', $participant->participant_type)
            ->where('recipient_id', $participant->participant_id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    /**
     * Applies one folder action to the person's own copies of the given threads.
     *
     * @param  list<int>  $threadIds
     */
    public function apply(Model $person, array $threadIds, string $action): int
    {
        $query = MailParticipant::query()->of($person)->whereIn('thread_id', $threadIds);

        if ($action === 'read') {
            $count = 0;

            foreach ($query->get() as $participant) {
                $this->markRead($participant);
                $count++;
            }

            return $count;
        }

        return $query->update(match ($action) {
            'unread' => ['unread' => true],
            'star' => ['starred_at' => now()],
            'unstar' => ['starred_at' => null],
            'archive' => ['archived_at' => now()],
            'unarchive' => ['archived_at' => null],
            'trash' => ['trashed_at' => now()],
            'restore' => ['trashed_at' => null],
        });
    }

    /**
     * «تعليم الكل كمقروء»: every unread thread in the person's inbox.
     */
    public function markAllRead(Model $person): int
    {
        $ids = MailParticipant::query()->of($person)->where('unread', true)->pluck('thread_id')->all();

        return $ids === [] ? 0 : $this->apply($person, $ids, 'read');
    }

    /**
     * @param  array<string, array{person: Model, kind: string, keys?: list<string>}>  $people
     * @param  array<string, mixed>  $extra
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $stored
     */
    private function createMessage(MailThread $thread, Model $sender, string $body, bool $important, array $extra, array $people, array $files, array &$stored): MailMessage
    {
        $message = $thread->messages()->create([
            'sender_type' => $sender->getMorphClass(),
            'sender_id' => $sender->getKey(),
            'body' => $body,
            'important' => $important,
            ...$extra,
        ]);

        MailRecipient::query()->insert(array_values(array_map(fn (array $entry): array => [
            'message_id' => $message->getKey(),
            'recipient_type' => $entry['person']->getMorphClass(),
            'recipient_id' => $entry['person']->getKey(),
            'kind' => $entry['kind'],
        ], $people)));

        foreach ($people as $entry) {
            $participant = MailParticipant::query()->firstOrNew([
                'thread_id' => $thread->getKey(),
                'participant_type' => $entry['person']->getMorphClass(),
                'participant_id' => $entry['person']->getKey(),
            ]);

            $participant->forceFill([
                'unread' => true,
                'has_received' => true,
                'important' => $participant->important || $important,
                'archived_at' => null,
                'trashed_at' => null,
            ])->save();
        }

        $own = MailParticipant::query()->firstOrNew([
            'thread_id' => $thread->getKey(),
            'participant_type' => $sender->getMorphClass(),
            'participant_id' => $sender->getKey(),
        ]);
        $own->forceFill(['has_sent' => true, 'trashed_at' => null])->save();

        foreach ($files as $file) {
            $path = $file->store('mailbox/'.$thread->getKey().'/'.$message->getKey(), MailAttachment::DISK);

            if ($path === false) {
                throw new \RuntimeException('The attachment could not be stored.');
            }

            $stored[] = $path;
            $message->attachments()->create([
                'path' => $path,
                'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'mime' => $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }

        return $message;
    }

    /**
     * @param  list<string>  $stored
     */
    private function copyAttachments(MailMessage $original, MailMessage $message, array &$stored): void
    {
        $disk = Storage::disk(MailAttachment::DISK);

        foreach ($original->attachments as $attachment) {
            $path = 'mailbox/'.$message->thread_id.'/'.$message->getKey().'/'.basename($attachment->path);

            if (! $disk->exists($attachment->path) || ! $disk->copy($attachment->path, $path)) {
                continue;
            }

            $stored[] = $path;
            $message->attachments()->create([...$attachment->only(['name', 'mime', 'size']), 'path' => $path]);
        }
    }

    private function delivered(MailMessage $message, Model $sender): void
    {
        $message->loadMissing(['thread', 'recipients.recipient']);

        $this->notifier->mailReceived(
            $message,
            $sender,
            $message->recipients->map(fn (MailRecipient $recipient): ?Model => $recipient->recipient)->filter()->values(),
        );
    }

    /**
     * Splits the people into one group per client company (or per agency that serves none of the
     * companies). People keyed "*" (the sender's side, admins, groups) go with every group.
     *
     * @param  array<string, array{person: Model, kind: string, keys: list<string>}>  $people
     * @param  list<Recipient>  $recipients
     * @return array<string, array<string, array{person: Model, kind: string, keys: list<string>}>>
     */
    private function partition(array $people, array $recipients): array
    {
        $clientIds = collect($people)->flatMap(fn (array $entry): array => $entry['keys'])
            ->filter(fn (string $key): bool => str_starts_with($key, 'client:'))
            ->map(fn (string $key): int => (int) substr($key, 7))
            ->unique()->values();

        $agencyOf = $clientIds->isEmpty() ? collect()
            : Client::query()->whereKey($clientIds->all())->pluck('agent_id', 'id');

        $resolve = function (array $keys) use ($agencyOf): array {
            $resolved = [];

            foreach ($keys as $key) {
                if (str_starts_with($key, 'agency:')) {
                    $served = $agencyOf->filter(fn (?int $agencyId): bool => $agencyId === (int) substr($key, 7))->keys();
                    $resolved = [...$resolved, ...($served->isEmpty() ? [$key] : $served->map(fn (int $id): string => 'client:'.$id)->all())];
                } else {
                    $resolved[] = $key;
                }
            }

            return array_values(array_unique($resolved));
        };

        foreach ($people as $key => $entry) {
            $people[$key]['keys'] = $resolve($entry['keys']);
        }

        $this->recipientKeys = [];

        foreach ($recipients as $recipient) {
            $this->recipientKeys[$recipient->token] = $resolve($recipient->keys);
        }

        $partitions = collect($people)->flatMap(fn (array $entry): array => $entry['keys'])
            ->reject(fn (string $key): bool => $key === '*')->unique()->values();

        if ($partitions->isEmpty()) {
            return ['*' => $people];
        }

        return $partitions->mapWithKeys(fn (string $partition): array => [
            $partition => array_filter($people, fn (array $entry): bool => in_array('*', $entry['keys'], true) || in_array($partition, $entry['keys'], true)),
        ])->all();
    }

    /**
     * Which copy a person belongs in: their company, another agency, or every copy ("*") for admins and
     * the sending agent's own team.
     *
     * @return list<string>
     */
    private function personKeys(Model $person, Model $sender): array
    {
        return match (true) {
            $person instanceof ClientUser => ['client:'.$person->client_id],
            $person instanceof Agent => $sender instanceof Agent && $sender->agencyId() === $person->agencyId() ? ['*'] : ['agency:'.$person->agencyId()],
            default => ['*'],
        };
    }

    /**
     * The To / CC line of one copy: only the picks that concern it.
     *
     * @param  list<Recipient>  $recipients
     * @return list<array{t: string, id: ?int, name: ?string, detail: string}>
     */
    private function labels(array $recipients, string $partition): array
    {
        return array_values(array_map(
            fn (Recipient $recipient): array => $recipient->stored(),
            array_filter($recipients, function (Recipient $recipient) use ($partition): bool {
                $keys = $this->recipientKeys[$recipient->token] ?? $recipient->keys;

                return $partition === '*' || in_array('*', $keys, true) || in_array($partition, $keys, true);
            }),
        ));
    }
}
