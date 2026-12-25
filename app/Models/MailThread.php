<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One mailbox conversation: a subject and its messages. A thread holds the people of at most one client
 * company (`client_id`); sends to several companies are split into one thread each.
 */
#[Fillable(['subject', 'client_id', 'last_message_at'])]
class MailThread extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    /**
     * @return HasMany<MailMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MailMessage::class, 'thread_id')->oldest()->orderBy('id');
    }

    /**
     * @return HasOne<MailMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(MailMessage::class, 'thread_id')->latestOfMany();
    }

    /**
     * @return HasMany<MailParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(MailParticipant::class, 'thread_id');
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
