<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

/**
 * Reads a bilingual input (`field[ar]`, `field[en]`) into a translatable attribute value, keeping only
 * filled locales so blank English falls back to Arabic (06_I18N.md).
 */
trait ReadsTranslations
{
    /**
     * @return array<string, string>
     */
    protected function localized(string $field): array
    {
        return array_filter([
            'ar' => trim((string) $this->input($field.'.ar')),
            'en' => trim((string) $this->input($field.'.en')),
        ], fn (string $text): bool => $text !== '');
    }

    /**
     * Validation rules for a bilingual input: Arabic required (or not), English optional.
     *
     * @return array<string, list<string>>
     */
    protected static function translatedRules(string $field, bool $required = true, int $max = 255): array
    {
        return [
            $field.'.ar' => [$required ? 'required' : 'nullable', 'string', 'max:'.$max],
            $field.'.en' => ['nullable', 'string', 'max:'.$max],
        ];
    }
}
