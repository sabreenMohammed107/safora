<?php

declare(strict_types=1);

namespace Database\Seeders\Concerns;

use App\Console\Commands\ExportSeedWorkbook;
use App\Services\Forms\FormTranslator;

/**
 * Reads the reference data exported from the seed workbook (`php artisan safora:seed:export`) and turns
 * its Arabic text into translatable values, taking English from the hand-kept glossary
 * (database/seeders/data/reference/translations_en.csv). Missing English falls back to Arabic.
 */
trait ReadsReferenceData
{
    /** @var array<string, string>|null */
    private static ?array $englishGlossary = null;

    /**
     * @return list<array<string, mixed>>
     */
    protected function referenceRows(string $file): array
    {
        $path = base_path(ExportSeedWorkbook::OUTPUT_DIRECTORY.'/'.$file);

        return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, string>|null null when the Arabic text is empty
     */
    protected function translated(?string $arabic): ?array
    {
        $arabic = trim((string) $arabic);

        if ($arabic === '') {
            return null;
        }

        self::$englishGlossary ??= FormTranslator::load(base_path(ExportSeedWorkbook::OUTPUT_DIRECTORY.'/translations_en.csv'));

        return array_filter(['ar' => $arabic, 'en' => self::$englishGlossary[$arabic] ?? '']);
    }

    /**
     * A translatable value encoded for bulk inserts (which skip the model's casts).
     */
    protected function translatedJson(?string $arabic): ?string
    {
        $value = $this->translated($arabic);

        return $value === null ? null : json_encode($value);
    }

    /**
     * Empty strings become null.
     */
    protected function nullable(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }
}
