<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/**
 * Names and short texts typed in one language (a company, a branch, a city, a person, a role) with an English
 * version next to them: the model lists them in ENGLISH_TEXT and the table has a `{field}_en` column. In the
 * English interface reading `$model->field` gives the English version when it is filled, otherwise what was typed;
 * the Arabic interface always gets what was typed. Writes always go to the column named, so forms must read the
 * typed value with typed() and the English one with `{field}_en`, never `$model->field`.
 */
trait HasEnglishText
{
    /**
     * @return list<string>
     */
    public static function englishTextFields(): array
    {
        return static::ENGLISH_TEXT;
    }

    /**
     * @param  string  $key
     */
    public function getAttributeValue($key): mixed
    {
        $value = parent::getAttributeValue($key);

        if (app()->getLocale() === 'en' && in_array($key, static::ENGLISH_TEXT, true)) {
            $english = $this->attributes[$key.'_en'] ?? null;

            if (is_string($english) && trim($english) !== '') {
                return $english;
            }
        }

        return $value;
    }

    /**
     * The value as it was typed, whatever the interface language (for edit forms and copies).
     */
    public function typed(string $field): ?string
    {
        $value = $this->attributes[$field] ?? null;

        return $value === null ? null : (string) $value;
    }

    /**
     * The value in one language: English falls back to what was typed.
     */
    public function textIn(string $field, string $locale): string
    {
        $english = $this->attributes[$field.'_en'] ?? null;

        if ($locale === 'en' && is_string($english) && trim($english) !== '') {
            return $english;
        }

        return (string) $this->typed($field);
    }
}
