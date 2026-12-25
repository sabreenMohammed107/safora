<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\MailParticipant;
use App\Models\MailThread;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Folder lists and counters of one person's mailbox.
 */
class MailboxQuery
{
    public const array FOLDERS = ['inbox', 'important', 'starred', 'sent', 'drafts', 'archive', 'trash'];

    /** @var array<string, int> */
    private array $unread = [];

    /**
     * @return LengthAwarePaginator<int, MailThread>
     */
    public function threads(Model $person, string $folder, string $search = ''): LengthAwarePaginator
    {
        $query = MailThread::query()
            ->join('mail_participants as p', 'p.thread_id', '=', 'mail_threads.id')
            ->where('p.participant_type', $person->getMorphClass())
            ->where('p.participant_id', $person->getKey())
            ->select('mail_threads.*', 'p.unread', 'p.important as marked_important', 'p.starred_at', 'p.archived_at', 'p.trashed_at')
            ->withCount('messages')
            ->withExists(['messages as has_attachments' => fn (Builder $messages) => $messages->has('attachments')])
            ->with(['latestMessage.sender']);

        match ($folder) {
            'important' => $query->where('p.important', true)->whereNull('p.trashed_at'),
            'starred' => $query->whereNotNull('p.starred_at')->whereNull('p.trashed_at'),
            'sent' => $query->where('p.has_sent', true)->whereNull('p.trashed_at'),
            'archive' => $query->whereNotNull('p.archived_at')->whereNull('p.trashed_at'),
            'trash' => $query->whereNotNull('p.trashed_at'),
            default => $query->where('p.has_received', true)->whereNull('p.archived_at')->whereNull('p.trashed_at'),
        };

        $search = trim($search);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $inner) => $inner
                ->where('mail_threads.subject', 'like', $like)
                ->orWhereExists(fn ($messages) => $messages->from('mail_messages')
                    ->whereColumn('mail_messages.thread_id', 'mail_threads.id')
                    ->where('mail_messages.body', 'like', $like)));
        }

        return $query->orderByDesc('mail_threads.last_message_at')->orderByDesc('mail_threads.id')->paginate(25)->withQueryString();
    }

    /**
     * @return LengthAwarePaginator<int, MailDraft>
     */
    public function drafts(Model $person): LengthAwarePaginator
    {
        return MailDraft::query()->ownedBy($person)->with('thread')->latest('updated_at')->paginate(25)->withQueryString();
    }

    /**
     * Unread threads in the inbox (the menu badge).
     */
    public function unreadCount(Model $person): int
    {
        return $this->unread[MailPeople::key($person)] ??= MailParticipant::query()->of($person)
            ->where('unread', true)->where('has_received', true)
            ->whereNull('archived_at')->whereNull('trashed_at')
            ->count();
    }

    /**
     * @return array<string, int>
     */
    public function counters(Model $person): array
    {
        return [
            'inbox' => $this->unreadCount($person),
            'important' => MailParticipant::query()->of($person)->where('unread', true)->where('important', true)->whereNull('trashed_at')->count(),
            'drafts' => MailDraft::query()->ownedBy($person)->count(),
        ];
    }

    /**
     * The messages of a thread with everything the page shows.
     *
     * @return Collection<int, MailMessage>
     */
    public function messages(MailThread $thread): Collection
    {
        return $thread->messages()->with(['sender', 'attachments', 'recipients.recipient'])->get();
    }
}
