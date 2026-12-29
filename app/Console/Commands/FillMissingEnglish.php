<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Translation\EnglishFiller;
use App\Services\Translation\EnglishTranslator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Gives every name and library text typed in Arabic only its English version (EnglishFiller): companies,
 * branches, cities, people, staff roles, and products, stages, hazards and limits added without English.
 * Glossaries first, Claude for the rest. Only empty English is filled.
 */
#[Signature('safora:english:fill {--dry-run : Only count what has no English yet}')]
#[Description('Fill the missing English of names and library texts typed in Arabic only')]
class FillMissingEnglish extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(EnglishFiller $filler): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! EnglishTranslator::enabled()) {
            $this->warn('Claude is off (no ANTHROPIC_API_KEY or ENGLISH_FILL_ENABLED=false): only the glossaries are used.');
        }

        $total = 0;

        foreach (EnglishFiller::models() as $class) {
            $missing = 0;
            $filled = 0;

            $class::query()->chunkById(200, function ($models) use ($filler, $dryRun, &$missing, &$filled): void {
                $waiting = $models->filter(fn (Model $model): bool => $filler->missing($model) !== []);
                $missing += $waiting->sum(fn (Model $model): int => count($filler->missing($model)));

                if (! $dryRun && $waiting->isNotEmpty()) {
                    $filled += $filler->fill($waiting->all());
                }
            });

            if ($missing > 0) {
                $this->line(sprintf('%-20s %5d without English%s', class_basename($class), $missing, $dryRun ? '' : ", {$filled} filled"));
            }

            $total += $dryRun ? $missing : $filled;
        }

        $this->info($dryRun ? "{$total} texts have no English." : "Filled {$total} English texts.");

        return self::SUCCESS;
    }
}
