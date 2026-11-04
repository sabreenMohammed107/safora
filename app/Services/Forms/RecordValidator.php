<?php

declare(strict_types=1);

namespace App\Services\Forms;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates a client record against the form's record fields (LayoutConverter) and keeps only those
 * fields. Values must match their type (choices store option *values*); a missing required value does
 * not block saving — the record is then a `draft`, otherwise `submitted` (03_BUSINESS_RULES.md §4).
 *
 * Nonconformity: any pass/fail field set to `fail` (or the EIB `result`). It stays *open* while the form
 * has a CAPA number field that is still empty — or always, for forms without one. Deviation and CAPA
 * logs with their own `status` choice are open while that status is open / in progress.
 *
 * @phpstan-type Outcome array{data: array<string, string|int|float|null>, status: 'draft'|'submitted', nonconforming: bool, open_nc: bool, record_date: ?string}
 */
class RecordValidator
{
    public const string DRAFT = 'draft';

    public const string SUBMITTED = 'submitted';

    /**
     * Values of a record's own `status` choice that keep it open (03_BUSINESS_RULES.md §4).
     *
     * @var list<string>
     */
    public const array OPEN_STATUSES = ['open', 'in_progress'];

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return Outcome
     *
     * @throws ValidationException
     */
    public function validate(array $fields, mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $rules = [];
        $attributes = [];

        foreach ($fields as $field) {
            $path = 'data.'.$field['key'];
            $attributes[$path] = FormText::in($field['label']);
            $rules[$path] = match ($field['type']) {
                'number' => ['nullable', 'numeric', 'between:-999999999,999999999'],
                'date' => ['nullable', 'date_format:Y-m-d'],
                'time' => ['nullable', 'date_format:H:i'],
                'datetime' => ['nullable', 'date_format:Y-m-d\TH:i'],
                'select', 'passfail' => ['nullable', Rule::in(array_column($field['options'] ?? [], 'value'))],
                'textarea' => ['nullable', 'string', 'max:5000'],
                default => ['nullable', 'string', 'max:1000'],
            };
        }

        Validator::make(['data' => $input], $rules, attributes: $attributes)->validate();

        $data = [];

        foreach ($fields as $field) {
            $value = $input[$field['key']] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $data[$field['key']] = match (true) {
                $value === null || $value === '' => null,
                $field['type'] === 'number' => $value + 0,
                default => (string) $value,
            };
        }

        $missing = collect($fields)->contains(fn (array $field): bool => $field['required'] && $data[$field['key']] === null);
        $nonconforming = collect($fields)->contains(fn (array $field): bool => in_array($field['type'], ['passfail', 'select'], true)
            && ($field['type'] === 'passfail' || $field['key'] === 'result')
            && $data[$field['key']] === 'fail');
        $hasCapaField = array_key_exists('capa', $data);
        $statusField = collect($fields)->first(fn (array $field): bool => $field['key'] === 'status' && $field['type'] === 'select');
        $firstDate = collect($fields)->first(fn (array $field): bool => $field['type'] === 'date' && is_string($data[$field['key']]));

        // Deviation / CAPA logs: the record's own open status decides whether it is still open.
        if ($statusField !== null) {
            $open = in_array($data['status'], self::OPEN_STATUSES, true);

            return [
                'data' => $data,
                'status' => $missing ? self::DRAFT : self::SUBMITTED,
                'nonconforming' => $nonconforming || $data['status'] !== null,
                'open_nc' => $open,
                'record_date' => $data['date'] ?? ($firstDate ? $data[$firstDate['key']] : null),
            ];
        }

        return [
            'data' => $data,
            'status' => $missing ? self::DRAFT : self::SUBMITTED,
            'nonconforming' => $nonconforming,
            'open_nc' => $nonconforming && (! $hasCapaField || $data['capa'] === null),
            'record_date' => is_string($data['date'] ?? null) ? $data['date'] : ($firstDate ? $data[$firstDate['key']] : null),
        ];
    }
}
