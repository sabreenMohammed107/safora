<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One message of a mailbox thread. `to_label` / `cc_label` keep what the sender picked (a branch, a
 * company, «فريق SAFORA»…) for display; `recipients` are the people it reached, with read receipts.
 */
#[Fillable(['thread_id', 'sender_type', 'sender_id', 'body', 'important', 'to_label', 'cc_label', 'forwarded_from_id'])]
class MailMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'important' => 'boolean',
            'to_label' => 'array',
            'cc_label' => 'array',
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
    public function sender(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<MailRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(MailRecipient::class, 'message_id');
    }

    /**
     * @return HasMany<MailAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(MailAttachment::class, 'message_id');
    }

    public function isFrom(Model $person): bool
    {
        return $this->sender_type === $person->getMorphClass() && (int) $this->sender_id === (int) $person->getKey();
    }
}
