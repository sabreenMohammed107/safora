<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Services\Spreadsheet\WorkbookReader;

/**
 * Reads an .xlsx workbook without extra packages (App\Services\Spreadsheet\WorkbookReader): every sheet becomes a
 * list of rows keyed by its header row.
 */
trait ReadsWorkbook
{
    /**
     * Every sheet as a list of rows keyed by the sheet's header row.
     *
     * @return array<string, list<array<string, string>>>
     */
    protected function readWorkbook(string $path): array
    {
        /** @var array<string, list<array<string, string>>> */
        return (new WorkbookReader)->read($path);
    }
}
