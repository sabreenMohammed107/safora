<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\HaccpModule;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\HaccpRecord;
use App\Models\HaccpSeedMark;
use App\Services\Forms\RecordValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Fills a branch's copy of a linked module from its template, once per branch and section (Sprint 8,
 * prototype seedModule()): the template rows become ordinary records the branch then edits. The seed
 * mark (unique per branch + section) makes this happen only once, even across unlink / link again or
 * two requests at the same time; a section that already has records is never filled.
 */
class ModuleSeeder
{
    public function __construct(
        private readonly ModuleForms $forms,
        private readonly RecordValidator $validator,
    ) {}

    /**
     * Seeds every section of the item that has template rows. Returns how many records were created.
     */
    public function seed(ClientBranch $branch, HaccpModule $module, Model $item, ?ClientUser $user = null): int
    {
        $created = 0;

        foreach ($module->sections() as $section) {
            $created += $this->seedSection($branch, $module, $item, $section, $user);
        }

        return $created;
    }

    public function seedSection(ClientBranch $branch, HaccpModule $module, Model $item, string $section, ?ClientUser $user = null): int
    {
        $rows = $this->forms->seedRows($module, $item, $section, $branch);

        if ($rows === []) {
            return 0;
        }

        $fields = $this->forms->fields($module, $item, $section);

        return DB::transaction(function () use ($branch, $module, $item, $section, $user, $rows, $fields): int {
            $marked = HaccpSeedMark::query()->insertOrIgnore([
                'branch_id' => $branch->id,
                'module' => $module->value,
                'ref_id' => $item->getKey(),
                'section' => $section,
                'created_at' => now(),
            ]);

            $hasRecords = HaccpRecord::query()
                ->where('branch_id', $branch->id)
                ->where('module', $module)
                ->where('ref_id', $item->getKey())
                ->where('section', $section)
                ->exists();

            if ($marked === 0 || $hasRecords) {
                return 0;
            }

            foreach ($rows as $row) {
                HaccpRecord::create([
                    ...$this->validator->validate($fields, $this->fit($fields, $row)),
                    'client_id' => $branch->client_id,
                    'branch_id' => $branch->id,
                    'module' => $module,
                    'ref_id' => $item->getKey(),
                    'section' => $section,
                    'created_by' => $user?->id,
                    'updated_by' => $user?->id,
                ]);
            }

            return count($rows);
        });
    }

    /**
     * Template text is admin content, not user input: values that would not pass record validation
     * (an unknown choice, an over-long cell) are adjusted instead of failing the whole seed.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function fit(array $fields, array $row): array
    {
        foreach ($fields as $field) {
            $value = $row[$field['key']] ?? null;

            $row[$field['key']] = match (true) {
                $value === null => null,
                isset($field['options']) => in_array($value, array_column($field['options'], 'value'), true) ? $value : null,
                $field['type'] === 'number' => is_numeric($value) ? $value : null,
                is_string($value) => mb_substr($value, 0, $field['type'] === 'textarea' ? 5000 : 1000),
                default => $value,
            };
        }

        return $row;
    }
}
