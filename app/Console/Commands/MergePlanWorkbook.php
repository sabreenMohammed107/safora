<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsWorkbook;
use App\Services\Forms\FormTranslator;
use App\Services\Haccp\PlanWorkbookMerger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Adds a "new plans" workbook (docs/seed/SAFORA_Seed_New_Plans_*.xlsx) to the reference JSON on top of the
 * main workbook's export, using the review decisions in database/seeders/data/reference/merges/{workbook}.json.
 * Run it after every `safora:seed:export` (which rewrites the files from the main workbook alone), then re-seed.
 */
#[Signature('safora:seed:merge-plans {path=docs/seed/SAFORA_Seed_New_Plans_Dec2026.xlsx : The new-plans workbook}
    {--decisions= : The review decisions file (default: merges/{workbook}.json next to the reference data)}')]
#[Description('Merge a new-plans workbook into database/seeders/data/reference/*.json')]
class MergePlanWorkbook extends Command
{
    use ReadsWorkbook;

    /**
     * Execute the console command.
     */
    public function handle(PlanWorkbookMerger $merger): int
    {
        $path = base_path($this->argument('path'));
        $source = pathinfo($path, PATHINFO_FILENAME);
        $directory = base_path(ExportSeedWorkbook::OUTPUT_DIRECTORY);
        $decisionsPath = $this->option('decisions') !== null ? base_path($this->option('decisions')) : "{$directory}/merges/{$source}.json";

        foreach ([$path, $decisionsPath] as $file) {
            if (! is_file($file)) {
                $this->error("Not found: {$file}");

                return self::FAILURE;
            }
        }

        $reference = [];
        foreach (PlanWorkbookMerger::FILES as $file) {
            $reference[$file] = json_decode((string) file_get_contents("{$directory}/{$file}"), true, flags: JSON_THROW_ON_ERROR);
        }

        try {
            $result = $merger->merge(
                $source,
                $this->readWorkbook($path),
                $reference,
                json_decode((string) file_get_contents($decisionsPath), true, flags: JSON_THROW_ON_ERROR),
            );
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['files'] as $file => $rows) {
            file_put_contents("{$directory}/{$file}", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }

        $added = $this->extendGlossary("{$directory}/translations_en.csv", $result['glossary']);

        foreach ($result['report'] as $line) {
            str_starts_with($line, 'Warning: ') ? $this->warn($line) : $this->line($line);
        }

        $this->info("Merged {$source} ({$added} English names added to translations_en.csv). Re-seed to load the data.");

        return self::SUCCESS;
    }

    /**
     * Appends the English names the glossary does not have yet.
     *
     * @param  array<string, string>  $names  Arabic → English
     */
    private function extendGlossary(string $path, array $names): int
    {
        $missing = array_diff_key($names, FormTranslator::load($path));

        if ($missing === []) {
            return 0;
        }

        $contents = (string) file_get_contents($path);
        $handle = fopen($path, 'a');

        if (! str_ends_with($contents, "\n")) {
            fwrite($handle, "\n");
        }

        foreach ($missing as $arabic => $english) {
            fputcsv($handle, [$arabic, $english], escape: '');
        }

        fclose($handle);

        return count($missing);
    }
}
