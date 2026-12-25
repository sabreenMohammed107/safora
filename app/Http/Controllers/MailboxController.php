<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Mailbox\MailboxMessageRequest;
use App\Models\ClientUser;
use App\Models\MailAttachment;
use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\MailParticipant;
use App\Models\MailThread;
use App\Services\Mailbox\Mailbox;
use App\Services\Mailbox\MailboxQuery;
use App\Services\Mailbox\MailPeople;
use App\Services\Mailbox\MessageTranslator;
use App\Services\Mailbox\RecipientDirectory;
use App\Services\Mailbox\TranslationFailed;
use App\Services\PortalSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The mailbox of whoever is signed in, in the admin, agent or portal area (same pages, the area's
 * layout). Every thread, message, attachment and draft is reachable only by the people on it (404).
 * During an admin / agent visit to the portal the portal mailbox is closed (403): they use their own.
 */
class MailboxController extends Controller
{
    public const array ACTIONS = ['read', 'unread', 'star', 'unstar', 'archive', 'unarchive', 'trash', 'restore'];

    public function __construct(
        private readonly Mailbox $mailbox,
        private readonly MailboxQuery $query,
        private readonly RecipientDirectory $directory,
    ) {}

    public function index(Request $request): View
    {
        $person = $this->person($request);
        $folder = in_array($request->query('folder'), MailboxQuery::FOLDERS, true) ? $request->query('folder') : 'inbox';
        $search = $request->string('q')->trim()->value();

        return view('mailbox.index', [
            ...$this->shared($request, $person),
            'folder' => $folder,
            'search' => $search,
            'threads' => $folder === 'drafts' ? null : $this->query->threads($person, $folder, $search),
            'drafts' => $folder === 'drafts' ? $this->query->drafts($person) : null,
        ]);
    }

    public function create(Request $request): View
    {
        $person = $this->person($request);
        $draftId = (int) ($request->query('draft') ?? $request->old('draft'));
        $draft = $draftId > 0 ? MailDraft::query()->ownedBy($person)->whereKey($draftId)->first() : null;
        abort_if($request->filled('draft') && $draft === null, 404);
        $to = $draft?->to ?? array_values(array_filter(explode(',', (string) $request->query('to', ''))));

        return view('mailbox.compose', [
            ...$this->shared($request, $person),
            'mode' => 'new',
            'draft' => $draft,
            'original' => null,
            'to' => $this->directory->describeTokens($person, $to),
            'cc' => $this->directory->describeTokens($person, $draft?->cc ?? []),
            'subject' => $draft?->subject ?? '',
            'body' => $draft?->body ?? '',
        ]);
    }

    public function store(MailboxMessageRequest $request): RedirectResponse
    {
        $person = $this->person($request);

        $threads = $this->mailbox->send($person, $request->tokens('to'), $request->tokens('cc'), $request->subject(), $request->body(), $request->boolean('important'), $request->attachments());
        $this->discardDraft($request, $person);

        return $this->afterSend($request, $threads->count(), $threads->first());
    }

    public function show(Request $request, MailThread $thread): View
    {
        $person = $this->person($request);
        $participant = $this->participantOr404($thread, $person);
        $this->mailbox->markRead($participant);

        return view('mailbox.show', [
            ...$this->shared($request, $person),
            'thread' => $thread,
            'participant' => $participant->refresh(),
            'messages' => $this->query->messages($thread),
            'replyDraft' => MailDraft::query()->ownedBy($person)->where('thread_id', $thread->getKey())->latest('updated_at')->first(),
        ]);
    }

    public function reply(MailboxMessageRequest $request, MailThread $thread): RedirectResponse
    {
        $person = $this->person($request);
        $this->participantOr404($thread, $person);

        $message = $this->mailbox->reply($thread, $person, $request->body(), $request->boolean('all'), $request->boolean('important'), $request->attachments());
        $this->discardDraft($request, $person);

        return redirect()->to(route($this->area($request).'.mailbox.show', $thread).'#message-'.$message->getKey())
            ->with('status', __('mailbox.flash.sent'));
    }

    public function forward(Request $request, MailMessage $message): View
    {
        $person = $this->person($request);
        $this->participantOr404($message->thread, $person);

        return view('mailbox.compose', [
            ...$this->shared($request, $person),
            'mode' => 'forward',
            'draft' => null,
            'original' => $message->load(['sender', 'attachments', 'thread']),
            'to' => [],
            'cc' => [],
            'subject' => $this->mailbox->forwardSubject($message->thread->subject),
            'body' => '',
        ]);
    }

    /**
     * A temporary machine translation of one message (Arabic ↔ English), asked for by a participant.
     */
    public function translate(Request $request, MailMessage $message, MessageTranslator $translator): JsonResponse
    {
        abort_unless(MessageTranslator::enabled(), 404);
        $person = $this->person($request);
        $this->participantOr404($message->thread, $person);
        abort_if(MessageTranslator::language($message->body) === null, 422);

        try {
            $translation = $translator->translate($message);
        } catch (TranslationFailed|ConnectionException|RequestException $exception) {
            report($exception);

            return response()->json(['message' => __('mailbox.translate.failed')], 503);
        }

        return response()->json([
            ...$translation,
            'notice' => __('mailbox.translate.notice', [
                'source' => __('mailbox.translate.languages.'.$translation['source']),
                'target' => __('mailbox.translate.languages.'.$translation['target']),
            ]),
            'original' => __('mailbox.translate.original', ['language' => __('mailbox.translate.languages.'.$translation['source'])]),
            'direction' => $translation['target'] === 'ar' ? 'rtl' : 'ltr',
        ]);
    }

    public function forwardStore(MailboxMessageRequest $request, MailMessage $message): RedirectResponse
    {
        $person = $this->person($request);
        $this->participantOr404($message->thread, $person);

        $threads = $this->mailbox->forward($message, $person, $request->tokens('to'), $request->tokens('cc'), $request->body(), $request->boolean('important'), $request->attachments());

        return $this->afterSend($request, $threads->count(), $threads->first());
    }

    /**
     * One folder action on one thread (read, unread, star, archive, trash and their opposites).
     */
    public function update(Request $request, MailThread $thread): RedirectResponse
    {
        $person = $this->person($request);
        $this->participantOr404($thread, $person);
        $action = $request->validate(['action' => ['required', Rule::in(self::ACTIONS)]])['action'];

        $this->mailbox->apply($person, [$thread->getKey()], $action);

        if (in_array($action, ['archive', 'trash', 'unread'], true)) {
            return redirect()->route($this->area($request).'.mailbox.index')->with('status', __('mailbox.flash.'.$action));
        }

        return back();
    }

    /**
     * The same actions on the threads ticked in a folder list.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(self::ACTIONS)],
            'threads' => ['required', 'array', 'max:100'],
            'threads.*' => ['integer'],
        ]);

        $count = $this->mailbox->apply($person, array_map('intval', $data['threads']), $data['action']);

        return back()->with('status', trans_choice('mailbox.flash.bulk', $count, ['count' => $count]));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $count = $this->mailbox->markAllRead($this->person($request));

        return back()->with('status', trans_choice('mailbox.flash.bulk', $count, ['count' => $count]));
    }

    public function attachment(Request $request, MailAttachment $attachment): BinaryFileResponse|StreamedResponse
    {
        $person = $this->person($request);
        $this->participantOr404($attachment->message->thread, $person);

        $disk = Storage::disk(MailAttachment::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        $headers = ['X-Content-Type-Options' => 'nosniff'];

        if ($attachment->isImage() || $attachment->mime === 'application/pdf') {
            return response()->file($disk->path($attachment->path), [
                ...$headers,
                'Content-Type' => $attachment->mime,
                'Content-Disposition' => 'inline; filename="'.addcslashes($attachment->name, '"\\').'"',
            ]);
        }

        return $disk->download($attachment->path, $attachment->name, $headers);
    }

    /**
     * Picker suggestions (JSON) for the To / CC fields.
     */
    public function recipients(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->directory->search($this->person($request), mb_substr($request->string('q')->value(), 0, 80))]);
    }

    /**
     * Saves the message being written (JSON, from the compose page or a reply box) and returns its id.
     */
    public function saveDraft(Request $request): JsonResponse
    {
        $person = $this->person($request);
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'mode' => ['required', Rule::in(['new', 'reply', 'reply_all'])],
            'thread' => ['nullable', 'integer'],
            'to' => ['nullable', 'array', 'max:50'],
            'to.*' => ['string', 'max:64'],
            'cc' => ['nullable', 'array', 'max:50'],
            'cc.*' => ['string', 'max:64'],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:20000'],
            'important' => ['boolean'],
        ]);

        $thread = null;

        if ($data['mode'] !== 'new') {
            $thread = MailThread::query()->find((int) ($data['thread'] ?? 0));
            abort_if($thread === null || $this->mailbox->participant($thread, $person) === null, 404);
        }

        $draft = isset($data['id']) ? $this->draft($request, (int) $data['id']) : new MailDraft([
            'owner_type' => $person->getMorphClass(),
            'owner_id' => $person->getKey(),
        ]);

        $draft->fill([
            'thread_id' => $thread?->getKey(),
            'mode' => $data['mode'],
            'to' => $data['mode'] === 'new' ? array_values($data['to'] ?? []) : null,
            'cc' => $data['mode'] === 'new' ? array_values($data['cc'] ?? []) : null,
            'subject' => $data['mode'] === 'new' ? ($data['subject'] ?? null) : null,
            'body' => $data['body'] ?? null,
            'important' => (bool) ($data['important'] ?? false),
        ])->save();

        return response()->json(['id' => $draft->getKey(), 'saved_at' => now()->format('H:i')]);
    }

    public function destroyDraft(Request $request, MailDraft $draft): RedirectResponse
    {
        $this->draft($request, (int) $draft->getKey())->delete();

        return redirect()->route($this->area($request).'.mailbox.index', ['folder' => 'drafts'])->with('status', __('mailbox.flash.draft_deleted'));
    }

    /**
     * Layout area, the person and the folder counters every mailbox page shows.
     *
     * @return array<string, mixed>
     */
    private function shared(Request $request, Model $person): array
    {
        return [
            'area' => $this->area($request),
            'me' => $person,
            'counters' => $this->query->counters($person),
        ];
    }

    private function afterSend(Request $request, int $count, ?MailThread $first): RedirectResponse
    {
        $area = $this->area($request);

        return ($count === 1 && $first !== null
            ? redirect()->route($area.'.mailbox.show', $first)
            : redirect()->route($area.'.mailbox.index', ['folder' => 'sent']))
            ->with('status', $count > 1 ? __('mailbox.flash.sent_split', ['count' => $count]) : __('mailbox.flash.sent'));
    }

    private function discardDraft(Request $request, Model $person): void
    {
        if ($request->filled('draft')) {
            MailDraft::query()->ownedBy($person)->whereKey($request->integer('draft'))->delete();
        }
    }

    private function draft(Request $request, int $id): MailDraft
    {
        return MailDraft::query()->ownedBy($this->person($request))->whereKey($id)->firstOrFail();
    }

    private function participantOr404(MailThread $thread, Model $person): MailParticipant
    {
        $participant = $this->mailbox->participant($thread, $person);
        abort_if($participant === null, 404);

        return $participant;
    }

    private function person(Request $request): Model
    {
        $person = $request->user();

        abort_if($person instanceof ClientUser && ($person->isSupportAccount() || app(PortalSession::class)->isImpersonated()), 403);
        abort_unless($person instanceof Model && MailPeople::canUse($person), 403);

        return $person;
    }

    /**
     * "admin", "agent" or "portal": the route-name prefix and layout of the area the user is in.
     */
    private function area(Request $request): string
    {
        return match (true) {
            $request->routeIs('admin.*') => 'admin',
            $request->routeIs('agent.*') => 'agent',
            default => 'portal',
        };
    }
}
