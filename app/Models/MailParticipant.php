<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One person's copy of a thread: unread, star, archive and trash are theirs alone.
 */
#[Fillable(['thread_id', 'participant_type', 'participant_id', 'unread', 'important', 'has_received', 'has_sent', 'starred_at', 'archived_at', 'trashed_at'])]
class MailParticipant extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unread' => 'boolean',
            'important' => 'boolean',
            'has_received' => 'boolean',
            'has_sent' => 'boolean',
            'starred_at' => 'datetime',
            'archived_at' => 'datetime',
            'trashed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<MailThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(MailThread::class, 'thread_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function participant(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function of(Builder $query, Model $person): void
    {
        $query->where('participant_type', $person->getMorphClass())->where('participant_id', $person->getKey());
    }
}
