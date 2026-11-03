<?php

declare(strict_types=1);

namespace App\Services\Forms;

/**
 * Bilingual text inside form configs: `{"ar": "…", "en": "…"}` (06_I18N.md §3). English may be
 * empty; display falls back to Arabic, like every other translated content.
 */
final class FormText
{
    /**
     * @return array{ar: string, en: string}
     */
    public static function make(string $ar, string $en = ''): array
    {
        return ['ar' => $ar, 'en' => $en];
    }

    /**
     * The same text from the app's translation files in both languages.
     *
     * @param  array<string, mixed>  $replace
     * @return array{ar: string, en: string}
     */
    public static function trans(string $key, array $replace = []): array
    {
        return ['ar' => __($key, $replace, 'ar'), 'en' => __($key, $replace, 'en')];
    }

    /**
     * @param  array{ar?: ?string, en?: ?string}|string|null  $text
     */
    public static function in(array|string|null $text, ?string $locale = null): string
    {
        if (! is_array($text)) {
            return (string) $text;
        }

        $locale ??= app()->getLocale();

        return filled($text[$locale] ?? null) ? (string) $text[$locale] : (string) ($text['ar'] ?? '');
    }

    /**
     * Joins two bilingual texts per language ("Category — item").
     *
     * @param  array{ar: string, en: string}  $first
     * @param  array{ar: string, en: string}  $second
     * @return array{ar: string, en: string}
     */
    public static function join(array $first, array $second, string $glue = ' — '): array
    {
        return [
            'ar' => $first['ar'].$glue.$second['ar'],
            'en' => filled($first['en']) || filled($second['en']) ? self::in($first, 'en').$glue.self::in($second, 'en') : '',
        ];
    }
}
