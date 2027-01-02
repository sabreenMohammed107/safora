<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The whole PRP group ↔ client sector matrix, posted as links[group id][] = sector category id. A client
 * sector may be in several groups, so there is no `distinct` rule (it compares across every group); duplicates are dropped.
 */
class ProgramGroupSectorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'links' => ['nullable', 'array'],
            'links.*' => ['array'],
            'links.*.*' => ['integer', Rule::exists('sector_categories', 'id')],
        ];
    }

    /**
     * Sector category ids per group id; groups that were not posted have none.
     *
     * @return array<int, list<int>>
     */
    public function links(): array
    {
        return collect((array) $this->validated('links', []))
            ->mapWithKeys(fn (array $categoryIds, int|string $groupId): array => [(int) $groupId => array_values(array_unique(array_map('intval', $categoryIds)))])
            ->all();
    }
}
