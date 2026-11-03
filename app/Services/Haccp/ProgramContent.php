<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\HaccpProgram;
use App\Models\HaccpProgramCustom;
use App\Services\Forms\FormText;

/**
 * The PRP program text a company reads: its own version where it customised a field, otherwise the
 * SAFORA template — per field and per language (blank English falls back to Arabic).
 */
final class ProgramContent
{
    /**
     * @return array<string, string> field => text, in HaccpProgramCustom::FIELDS order
     */
    public static function for(HaccpProgram $program, ?HaccpProgramCustom $custom, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $content = [];

        foreach (HaccpProgramCustom::FIELDS as $field) {
            $own = $custom?->fields[$field] ?? null;
            $content[$field] = filled($own['ar'] ?? null)
                ? FormText::in(['ar' => $own['ar'], 'en' => $own['en'] ?? ''], $locale)
                : (string) $program->getTranslation($field, $locale);
        }

        return $content;
    }
}
