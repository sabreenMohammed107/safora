<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Translation\NameText;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Stores an event key plus its parameters, rendered via lang/{locale}/activity.php
 * so the same entry reads correctly in Arabic and English.
 */
#[Fillable(['client_id', 'actor_name', 'event', 'properties'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'properties' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * The admin or client user who performed the action (null for system events).
     *
     * @return MorphTo<Model, $this>
     */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The entry in the given (or current) language; stored plan codes and billing cycles
     * are shown as their translated names.
     */
    public function description(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        // Older entries (e.g. "impersonated") were stored without a name; fall back to who did it.
        $properties = NameText::all($this->properties ?? [], $locale) + ['name' => $this->actorLabel($locale)];

        if (isset($properties['plan'])) {
            $plan = once(fn () => Plan::all()->keyBy('code'))->get($properties['plan']);
            $properties['plan'] = $plan?->getTranslation('name', $locale) ?? $properties['plan'];
        }

        if (isset($properties['cycle'])) {
            $properties['cycle'] = __('common.cycles.'.$properties['cycle'], [], $locale);
        }

        if (isset($properties['disposition'])) {
            $properties['disposition'] = __('monitoring.disposition.'.$properties['disposition'], [], $locale);
        }

        return __('activity.'.$this->event, $properties, $locale);
    }

    /**
     * Who did it, in a language: the person's current name when the record is loaded (English when it has one),
     * else the name stored with the entry; the registering contact for a registration.
     */
    public function actorLabel(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        if ($this->actor_name === 'system') {
            return __('common.system', [], $locale);
        }

        $actor = $this->relationLoaded('actor') ? $this->actor : null;

        if ($actor !== null && method_exists($actor, 'textIn')) {
            return $actor->textIn('name', $locale);
        }

        $client = $this->relationLoaded('client') ? $this->client : null;

        if ($actor === null && $client !== null && $this->actor_name === $client->typed('contact_name')) {
            return $client->textIn('contact_name', $locale);
        }

        return (string) $this->actor_name;
    }
}
