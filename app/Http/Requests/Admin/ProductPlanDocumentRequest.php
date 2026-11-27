<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\StageHazardClass;
use App\Services\Haccp\RawMaterialLibrary;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A product's HACCP plan saved from the plans page (5_HACCPPlans.html): document control, description
 * items, raw materials, the stages in order, the hazards at each stage and the texts of their limits.
 */
class ProductPlanDocumentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (route middleware: can:haccp.manage).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:2000'];

        return [
            'version' => ['nullable', 'string', 'max:32'],
            'issueDate' => ['nullable', 'string', 'max:32'],
            'reviewCycle' => ['nullable', 'string', 'max:255'],
            'scope' => $text,
            'docStatus' => $text,

            'product' => ['array', 'max:60'],
            'product.*.item' => ['nullable', 'string', 'max:255'],
            'product.*.value' => $text,
            'product.*.custom' => ['boolean'],

            'raw' => ['array', 'max:80'],
            'raw.*.key' => ['nullable', 'string', 'max:16'],
            'raw.*.name' => ['nullable', 'string', 'max:255'],
            'raw.*.role' => ['required', Rule::in(RawMaterialLibrary::ROLES)],
            'raw.*.pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'raw.*.nature' => ['nullable', 'string', 'max:255'],
            'raw.*.allergens' => ['array'],
            'raw.*.allergens.*' => [Rule::in(RawMaterialLibrary::ALLERGENS)],
            'raw.*.halal' => ['boolean'],
            'raw.*.hazards' => $text,
            'raw.*.storage' => $text,
            'raw.*.spec' => $text,
            'raw.*.supplier' => ['nullable', 'string', 'max:255'],
            'raw.*.origin' => ['nullable', 'string', 'max:255'],

            'flow' => ['array', 'max:80'],
            'flow.*.code' => ['required', 'string', 'max:24', 'distinct'],
            'flow.*.name' => ['required', 'string', 'max:255'],
            'flow.*.cond' => ['boolean'],

            'hazards' => ['array', 'max:600'],
            'hazards.*.stage' => ['required', 'string', 'max:24'],
            'hazards.*.hazard' => ['required', 'string', 'max:16'],
            'hazards.*.s' => ['nullable', 'integer', 'between:1,5'],
            'hazards.*.l' => ['nullable', 'integer', 'between:1,5'],
            'hazards.*.cls' => ['nullable', Rule::enum(StageHazardClass::class)],
            'hazards.*.measure' => $text,
            'hazards.*.just' => $text,
            'hazards.*.cand' => ['boolean'],

            'limits' => ['array', 'max:1500'],
            'limits.*.code' => ['nullable', 'string', 'max:24'],
            'limits.*.stage' => ['required', 'string', 'max:24'],
            'limits.*.hazard' => ['required', 'string', 'max:16'],
            'limits.*.text' => $text,
            'limits.*.mon' => $text,
            'limits.*.resp' => $text,
            'limits.*.corr' => $text,
            'limits.*.ver' => $text,
        ];
    }

    /**
     * A hazard appears once per stage, and the declared shares of the raw materials add up to 100 % at most.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $keys = array_map(fn (array $row): string => ($row['stage'] ?? '').'|'.($row['hazard'] ?? ''), (array) $this->input('hazards', []));

                if (count($keys) !== count(array_unique($keys))) {
                    $validator->errors()->add('hazards', __('plans.errors.duplicate_hazard'));
                }

                $total = array_sum(array_map(fn (array $row): float => (float) ($row['pct'] ?? 0), (array) $this->input('raw', [])));

                if ($total > 100.01) {
                    $validator->errors()->add('raw', __('plans.errors.raw_total', ['total' => round($total, 2)]));
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function plan(): array
    {
        $data = $this->validated();

        return [
            'version' => trim((string) ($data['version'] ?? '')),
            'issueDate' => trim((string) ($data['issueDate'] ?? '')),
            'reviewCycle' => trim((string) ($data['reviewCycle'] ?? '')),
            'scope' => trim((string) ($data['scope'] ?? '')),
            'docStatus' => trim((string) ($data['docStatus'] ?? '')),
            'product' => array_map(fn (array $row): array => ['item' => (string) ($row['item'] ?? ''), 'value' => (string) ($row['value'] ?? ''), 'custom' => (bool) ($row['custom'] ?? false)], $data['product'] ?? []),
            'raw' => $data['raw'] ?? [],
            'flow' => array_map(fn (array $row): array => ['code' => $row['code'], 'name' => $row['name'], 'cond' => (bool) ($row['cond'] ?? false)], $data['flow'] ?? []),
            'hazards' => array_map(fn (array $row): array => [...$row, 's' => $row['s'] ?? null, 'l' => $row['l'] ?? null, 'cls' => $row['cls'] ?? null, 'measure' => $row['measure'] ?? '', 'just' => $row['just'] ?? ''], $data['hazards'] ?? []),
            'limits' => $data['limits'] ?? [],
        ];
    }
}
