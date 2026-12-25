<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An unsent message saved while it is written: a new message (`mode` new) or a reply in a thread
 * (reply / reply_all). Recipients are the picker's tokens; files are only chosen when sending.
 */
#[Fillable(['owner_type', 'owner_id', 'thread_id', 'mode', 'to', 'cc', 'subject', 'body', 'important'])]
class MailDraft extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'important' => 'boolean',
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
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, Model $person): void
    {
        $query->where('owner_type', $person->getMorphClass())->where('owner_id', $person->getKey());
    }
}
