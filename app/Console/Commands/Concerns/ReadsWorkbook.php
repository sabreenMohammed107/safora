<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads an .xlsx workbook without extra packages: every sheet becomes a list of rows keyed by its header row.
 */
trait ReadsWorkbook
{
    private const string MAIN_NAMESPACE = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @var list<string> */
    private array $sharedStrings = [];

    /**
     * Every sheet as a list of rows keyed by the sheet's header row.
     *
     * @return array<string, list<array<string, string>>>
     */
    protected function readWorkbook(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open workbook {$path}");
        }

        $this->sharedStrings = $this->readSharedStrings($zip);

        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $relations = $this->xml($zip, 'xl/_rels/workbook.xml.rels');

        $targets = [];
        foreach ($relations->children('http://schemas.openxmlformats.org/package/2006/relationships') as $relation) {
            $attributes = $relation->attributes();
            $targets[(string) $attributes['Id']] = ltrim((string) $attributes['Target'], '/');
        }

        $sheets = [];
        foreach ($workbook->children(self::MAIN_NAMESPACE)->sheets->sheet as $sheet) {
            $relationId = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $target = $targets[$relationId];
            $sheets[(string) $sheet->attributes()['name']] = $this->readSheet($zip, str_starts_with($target, 'xl/') ? $target : 'xl/'.$target);
        }

        $zip->close();

        return $sheets;
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $strings = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')->children(self::MAIN_NAMESPACE)->si as $item) {
            $item->registerXPathNamespace('m', self::MAIN_NAMESPACE);
            $strings[] = implode('', array_map('strval', $item->xpath('.//m:t') ?: []));
        }

        return $strings;
    }

    /**
     * @return list<array<string, string>>
     */
    private function readSheet(ZipArchive $zip, string $entry): array
    {
        $header = null;
        $rows = [];

        foreach ($this->xml($zip, $entry)->children(self::MAIN_NAMESPACE)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $column = preg_replace('/\d+/', '', (string) $cell->attributes()['r']);
                $cells[$this->columnIndex($column)] = $this->cellValue($cell);
            }

            if ($cells === [] || implode('', $cells) === '') {
                continue;
            }

            if ($header === null) {
                $header = array_map('trim', $cells);

                continue;
            }

            $record = [];
            foreach ($header as $index => $name) {
                if ($name !== '') {
                    $record[$name] = trim($cells[$index] ?? '');
                }
            }
            $rows[] = $record;
        }

        return $rows;
    }

    private function cellValue(SimpleXMLElement $cell): string
    {
        $type = (string) $cell->attributes()['t'];

        if ($type === 'inlineStr') {
            $cell->registerXPathNamespace('m', self::MAIN_NAMESPACE);

            return implode('', array_map('strval', $cell->xpath('.//m:t') ?: []));
        }

        $value = (string) $cell->v;

        return $type === 's' ? ($this->sharedStrings[(int) $value] ?? '') : $value;
    }

    private function columnIndex(string $column): int
    {
        $index = 0;
        foreach (str_split($column) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function xml(ZipArchive $zip, string $entry): SimpleXMLElement
    {
        $contents = $zip->getFromName($entry);

        if ($contents === false) {
            throw new RuntimeException("Missing {$entry} in workbook");
        }

        return new SimpleXMLElement($contents);
    }
}
