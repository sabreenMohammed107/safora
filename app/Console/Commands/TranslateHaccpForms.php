<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\HaccpForm;
use App\Services\Forms\FormTranslator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Applies the Arabic → English glossary to existing HACCP forms, filling only missing English
 * (06_I18N.md: untranslated text falls back to Arabic until a translator fills it in).
 */
#[Signature('haccp:forms:translate {--glossary= : CSV with ar,en columns (default: database/seeders/data/eib_translations.csv)}')]
#[Description('Fill missing English in HACCP forms from the translation glossary')]
class TranslateHaccpForms extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(FormTranslator $translator): int
    {
        $path = $this->option('glossary') ?: base_path(FormTranslator::DEFAULT_GLOSSARY);
        $glossary = FormTranslator::load($path);

        if ($glossary === []) {
            $this->error("No translations found in {$path}.");

            return self::FAILURE;
        }

        $texts = 0;
        $forms = 0;

        HaccpForm::query()->lazyById()->each(function (HaccpForm $form) use ($translator, $glossary, &$texts, &$forms): void {
            $filled = $translator->translate($form, $glossary);
            $texts += $filled;
            $forms += $filled > 0 ? 1 : 0;
        });

        $this->info("Filled {$texts} English texts in {$forms} forms (".count($glossary).' glossary entries).');

        return self::SUCCESS;
    }
}
