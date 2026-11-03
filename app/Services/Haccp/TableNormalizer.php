<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates the rows of a library JSON table (LibrarySchema) and rebuilds them from the schema's
 * columns only, so posted JSON can never add keys. Translatable cells become `{"ar","en"}`,
 * numbers numbers, selects one of their option values; rows left completely empty are dropped.
 */
class TableNormalizer
{
    public const int MAX_ROWS = 200;

    public const int MAX_TEXT = 2000;

    /**
     * @param  list<array{key: string, type: string, translatable: bool, options?: list<string>}>  $columns
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function normalize(array $columns, mixed $rows, string $attribute = 'rows'): array
    {
        $rows = is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
        $rules = [$attribute => ['array', 'max:'.self::MAX_ROWS]];

        foreach ($columns as $column) {
            $path = $attribute.'.*.'.$column['key'];
            $rules += match (true) {
                $column['translatable'] => [$path.'.ar' => ['nullable', 'string', 'max:'.self::MAX_TEXT], $path.'.en' => ['nullable', 'string', 'max:'.self::MAX_TEXT]],
                $column['type'] === 'number' => [$path => ['nullable', 'numeric', 'between:-999999,999999']],
                $column['type'] === 'select' => [$path => ['nullable', Rule::in($column['options'] ?? [])]],
                default => [$path => ['nullable', 'string', 'max:'.self::MAX_TEXT]],
            };
        }

        Validator::make([$attribute => $rows], $rules)->validate();

        $normalized = [];

        foreach ($rows as $row) {
            $clean = [];

            foreach ($columns as $column) {
                $value = $row[$column['key']] ?? null;
                $clean[$column['key']] = match (true) {
                    $column['translatable'] => ['ar' => trim((string) ($value['ar'] ?? '')), 'en' => trim((string) ($value['en'] ?? ''))],
                    $column['type'] === 'number' => is_numeric($value) ? $value + 0 : null,
                    default => trim((string) $value),
                };
            }

            if (collect($clean)->contains(fn (mixed $cell): bool => is_array($cell) ? $cell['ar'] !== '' || $cell['en'] !== '' : $cell !== null && $cell !== '')) {
                $normalized[] = $clean;
            }
        }

        return $normalized;
    }
}
