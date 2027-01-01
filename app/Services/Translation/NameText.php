<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Models\Admin;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;

/**
 * A name kept in a stored text (a timeline entry, a notification) in both languages: `{ar, en, ref}`, where `ar` is
 * what was typed, `en` its English version when it had one, and `ref` (`client:5:company`) the record it came from,
 * so English filled in later (EnglishFiller) still shows. in() reads it back in a language; plain strings stored
 * before pass through unchanged.
 */
final class NameText
{
    /** @var array<string, class-string<Model>> */
    private const array TYPES = [
        'client' => Client::class,
        'branch' => ClientBranch::class,
        'client_user' => ClientUser::class,
        'admin' => Admin::class,
        'agent' => Agent::class,
        'client_role' => ClientRole::class,
        'employee' => Employee::class,
    ];

    /**
     * The name of a record (HasEnglishText) or a translatable one (spatie) for storing.
     *
     * @return array{ar: string, en: string, ref?: string}|string
     */
    public static function of(?Model $model, string $field = 'name'): array|string
    {
        if ($model === null) {
            return '';
        }

        if ($model instanceof ClientRole && $model->key !== null) {
            return ['ar' => $model->displayNameIn('ar'), 'en' => $model->displayNameIn('en')];
        }

        if (method_exists($model, 'typed')) {
            $type = array_search($model::class, self::TYPES, true);

            return array_filter([
                'ar' => (string) $model->typed($field),
                'en' => (string) ($model->getAttributes()[$field.'_en'] ?? ''),
                'ref' => is_string($type) && $model->getKey() !== null ? $type.':'.$model->getKey().':'.$field : null,
            ], fn (?string $value): bool => $value !== null);
        }

        if (method_exists($model, 'getTranslation')) {
            return ['ar' => (string) $model->getTranslation($field, 'ar'), 'en' => (string) $model->getTranslation($field, 'en', false)];
        }

        return (string) $model->getAttribute($field);
    }

    /**
     * A stored name in a language (English falls back to the record's English, then to what was typed).
     */
    public static function in(mixed $value, ?string $locale = null): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        $locale ??= app()->getLocale();

        if ($locale === 'en') {
            if (filled($value['en'] ?? null)) {
                return (string) $value['en'];
            }

            $english = self::recordEnglish((string) ($value['ref'] ?? ''));

            if ($english !== null) {
                return $english;
            }
        }

        return (string) ($value['ar'] ?? $value['en'] ?? '');
    }

    /**
     * Stored values in a language: every `{ar, en}` value read with in().
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function all(array $values, ?string $locale = null): array
    {
        return array_map(fn (mixed $value): mixed => is_array($value) && (isset($value['ar']) || isset($value['en'])) ? self::in($value, $locale) : $value, $values);
    }

    /**
     * A record's name read now in a language (typed value, or its English), or $fallback when the record is gone.
     */
    public static function live(string $type, ?int $id, string $field, ?string $fallback, ?string $locale = null): ?string
    {
        $class = self::TYPES[$type] ?? null;

        if ($class === null || $id === null) {
            return $fallback;
        }

        $model = self::record($class, $id);

        return $model !== null ? $model->textIn($field, $locale ?? app()->getLocale()) : $fallback;
    }

    private static function recordEnglish(string $ref): ?string
    {
        if (substr_count($ref, ':') !== 2) {
            return null;
        }

        [$type, $id, $field] = explode(':', $ref);
        $class = self::TYPES[$type] ?? null;

        if ($class === null || ! in_array($field, $class::ENGLISH_TEXT, true)) {
            return null;
        }

        $model = self::record($class, (int) $id);
        $english = $model?->getAttributes()[$field.'_en'] ?? null;

        return filled($english) ? (string) $english : null;
    }

    /**
     * A record read once per request (once() is reset between requests and tests).
     *
     * @param  class-string<Model>  $class
     */
    private static function record(string $class, int $id): ?Model
    {
        return once(fn (): ?Model => $class::query()->find($id));
    }
}
