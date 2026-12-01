<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AssistantConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One admin chat with the assistant (App\Services\Assistant\AgentLoop). `messages` is the Claude exchange,
 * tool calls and results included; each message also carries an `at` time that is never sent to Claude.
 */
#[Fillable(['token', 'admin_id', 'locale', 'messages', 'user_messages', 'input_tokens', 'output_tokens', 'ip'])]
class AssistantConversation extends Model
{
    /** @use HasFactory<AssistantConversationFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'messages' => 'array',
            'user_messages' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }

    public static function start(Admin $admin, string $locale, ?string $ip): self
    {
        return self::create([
            'token' => Str::random(40),
            'admin_id' => $admin->id,
            'locale' => $locale,
            'messages' => [],
            'ip' => $ip,
        ]);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    /**
     * @return HasMany<PlanDraft, $this>
     */
    public function drafts(): HasMany
    {
        return $this->hasMany(PlanDraft::class);
    }
}
