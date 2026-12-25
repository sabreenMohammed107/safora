<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Forms\FormTranslator;
use App\Services\Haccp\LibraryTranslator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Applies the Arabic → English glossaries to the HACCP libraries (critical limits, CCP/OPRP, plan
 * templates and shared sections, traceability, PRP programs) and the reference plans (products, stages,
 * hazards, limits), filling only missing English.
 */
#[Signature('haccp:library:translate {--glossary= : CSV with ar,en columns (default: library, reference and form glossaries)}')]
#[Description('Fill missing English in the HACCP libraries from the translation glossary')]
class TranslateHaccpLibrary extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LibraryTranslator $translator): int
    {
        $path = $this->option('glossary');
        $glossary = $path
            ? FormTranslator::load($path)
            : FormTranslator::load(base_path(LibraryTranslator::DEFAULT_GLOSSARY))
                + FormTranslator::load(base_path(LibraryTranslator::REFERENCE_GLOSSARY))
                + FormTranslator::load(base_path(FormTranslator::DEFAULT_GLOSSARY));
        $path ??= LibraryTranslator::DEFAULT_GLOSSARY;

        if ($glossary === []) {
            $this->error("No translations found in {$path}.");

            return self::FAILURE;
        }

        ['texts' => $texts, 'rows' => $rows] = $translator->translateAll($glossary);

        $this->info("Filled {$texts} English texts in {$rows} library rows (".count($glossary).' glossary entries).');

        return self::SUCCESS;
    }
}
