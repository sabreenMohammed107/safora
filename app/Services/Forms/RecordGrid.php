<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Models\HaccpForm;
use App\Models\HaccpRecord;

/**
 * The form workspace's spreadsheet grid (11_ClientCenter.html, ws.formCode): the form's record fields
 * and the branch's records as plain data for the Alpine grid, in the current language. Saving a row goes
 * through the same RecordValidator as the full form.
 */
class RecordGrid
{
    /**
     * Records loaded into the grid (latest ones; older records stay in the print and the full forms).
     */
    public const int LIMIT = 1000;

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return list<array{key: string, label: string, type: string, required: bool, unit: ?string, section: ?string, options: list<array{value: string, label: string}>}>
     */
    public function columns(array $fields): array
    {
        return array_map(fn (array $field): array => [
            'key' => $field['key'],
            'label' => FormText::in($field['label']),
            'type' => $field['type'],
            'required' => (bool) $field['required'],
            'unit' => $field['unit'] ?? null,
            'section' => isset($field['section']) ? FormText::in($field['section']) : null,
            'options' => array_map(fn (array $option): array => [
                'value' => (string) $option['value'],
                'label' => FormText::in($option),
            ], $field['options'] ?? []),
        ], $fields);
    }

    /**
     * @return array{id: int, data: object, status: string, record_date: ?string, nonconforming: bool, open_nc: bool, author: ?string, updated_at: ?string, update_url: string, destroy_url: string}
     */
    public function row(HaccpForm $form, HaccpRecord $record): array
    {
        return [
            'id' => $record->id,
            'data' => (object) ($record->data ?? []),
            'status' => $record->status,
            'record_date' => $record->record_date?->toDateString(),
            'nonconforming' => (bool) $record->nonconforming,
            'open_nc' => (bool) $record->open_nc,
            'author' => $record->author?->name,
            'updated_at' => $record->updated_at?->format('Y-m-d H:i'),
            'update_url' => route('portal.prp.records.update', [$form, $record]),
            'destroy_url' => route('portal.prp.records.destroy', [$form, $record]),
        ];
    }
}
