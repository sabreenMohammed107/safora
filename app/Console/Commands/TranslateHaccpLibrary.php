<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Forms\FormTranslator;
use App\Services\Haccp\LibraryTranslator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Applies the Arabic → English glossary to the HACCP libraries (critical limits, CCP/OPRP, plan
 * templates and shared sections, traceability), filling only missing English.
 */
#[Signature('haccp:library:translate {--glossary= : CSV with ar,en columns (default: database/seeders/data/library_translations.csv)}')]
#[Description('Fill missing English in the HACCP libraries from the translation glossary')]
class TranslateHaccpLibrary extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LibraryTranslator $translator): int
    {
        $path = $this->option('glossary') ?: base_path(LibraryTranslator::DEFAULT_GLOSSARY);
        $glossary = FormTranslator::load($path);

        if ($glossary === []) {
            $this->error("No translations found in {$path}.");

            return self::FAILURE;
        }

        ['texts' => $texts, 'rows' => $rows] = $translator->translateAll($glossary);

        $this->info("Filled {$texts} English texts in {$rows} library rows (".count($glossary).' glossary entries).');

        return self::SUCCESS;
    }
}
