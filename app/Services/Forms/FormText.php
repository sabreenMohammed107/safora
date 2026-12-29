<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Services\Haccp\LibraryTranslator;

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
     * A library cell kept as plain text (a record code, sometimes a short Arabic phrase) in a language: outside
     * Arabic an Arabic phrase is read through the library glossary, anything else is shown as it is.
     */
    public static function plainIn(?string $text, ?string $locale = null): string
    {
        $text = (string) $text;
        $locale ??= app()->getLocale();

        if ($locale === 'ar' || preg_match('/\p{Arabic}/u', $text) !== 1) {
            return $text;
        }

        static $glossary = null;
        $glossary ??= FormTranslator::load(base_path(LibraryTranslator::DEFAULT_GLOSSARY));

        return $glossary[trim($text)] ?? $text;
    }

    /**
     * Rows of a library table with every plain-text cell read through plainIn() ({ar, en} cells are kept).
     *
     * @param  array<int, mixed>  $rows
     * @return array<int, mixed>
     */
    public static function plainRows(array $rows, ?string $locale = null): array
    {
        return array_map(fn (mixed $row): mixed => is_array($row)
            ? array_map(fn (mixed $cell): mixed => is_string($cell) ? self::plainIn($cell, $locale) : $cell, $row)
            : $row, $rows);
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
