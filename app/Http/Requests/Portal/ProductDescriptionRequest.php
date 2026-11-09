<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\ClientUser;
use App\Models\Product;
use App\Models\ProductDescription;
use App\Services\PortalSession;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A branch's product description. Raw materials and packaging must be the company's own (active, or
 * already part of this description); the shares of the raw materials may not add up to more than 100 %.
 */
class ProductDescriptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (route middleware: can:records.edit).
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
        /** @var ClientUser $user */
        $user = $this->user('client');
        $current = $this->currentDescription();

        $rawMaterialIds = $user->client->rawMaterials()->where('active', true)->pluck('id')
            ->merge($current?->rawMaterials()->pluck('raw_materials.id') ?? [])->unique()->values()->all();
        $packagingIds = $user->client->packagingMaterials()->where('active', true)->pluck('id')
            ->merge($current?->packagingMaterials()->pluck('packaging_materials.id') ?? [])->unique()->values()->all();

        return [
            'ph' => ['nullable', 'numeric', 'between:0,14'],
            'water_activity' => ['nullable', 'numeric', 'between:0,1'],
            'moisture' => ['nullable', 'numeric', 'between:0,100'],
            'processing' => ['nullable', 'string', 'max:2000'],
            'shelf_life' => ['nullable', 'string', 'max:120'],
            'storage_conditions' => ['nullable', 'string', 'max:255'],
            'intended_use' => ['nullable', 'string', 'max:2000'],
            'target_consumers' => ['nullable', 'string', 'max:2000'],
            'distribution' => ['nullable', 'string', 'max:255'],
            'labelling' => ['nullable', 'string', 'max:2000'],
            'raw_materials' => ['nullable', 'array', 'max:100'],
            'raw_materials.*.id' => ['required', 'integer', 'distinct', Rule::in($rawMaterialIds)],
            'raw_materials.*.percentage' => ['nullable', 'numeric', 'between:0,100'],
            'packaging_materials' => ['nullable', 'array', 'max:50'],
            'packaging_materials.*' => ['integer', 'distinct', Rule::in($packagingIds)],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $total = collect($this->validated('raw_materials', []))->sum(fn (array $row): float => (float) ($row['percentage'] ?? 0));

            if ($total > 100) {
                $validator->errors()->add('raw_materials', __('materials.validation.over_100', ['total' => rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.')]));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ph' => 'pH',
            'water_activity' => 'aw',
            'moisture' => __('materials.description.fields.moisture'),
            'raw_materials.*.id' => __('materials.raw.title'),
            'raw_materials.*.percentage' => __('materials.description.fields.percentage'),
            'packaging_materials.*' => __('materials.packaging.title'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function descriptionData(): array
    {
        $number = fn (string $key): ?float => $this->filled($key) ? (float) $this->input($key) : null;
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;

        return [
            'ph' => $number('ph'),
            'water_activity' => $number('water_activity'),
            'moisture' => $number('moisture'),
            ...collect(['processing', 'shelf_life', 'storage_conditions', 'intended_use', 'target_consumers', 'distribution', 'labelling'])
                ->mapWithKeys(fn (string $key): array => [$key => $text($key)])->all(),
        ];
    }

    /**
     * Raw materials keyed by id, in the submitted order, with their share.
     *
     * @return array<int, array{percentage: ?float, sort_order: int}>
     */
    public function composition(): array
    {
        return collect($this->validated('raw_materials', []))
            ->values()
            ->mapWithKeys(fn (array $row, int $index): array => [(int) $row['id'] => [
                'percentage' => isset($row['percentage']) && $row['percentage'] !== '' ? (float) $row['percentage'] : null,
                'sort_order' => $index + 1,
            ]])
            ->all();
    }

    /**
     * @return list<int>
     */
    public function packagingIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('packaging_materials', [])));
    }

    private function currentDescription(): ?ProductDescription
    {
        $branch = app(PortalSession::class)->currentBranch();
        $product = $this->route('product');

        return $branch && $product instanceof Product
            ? ProductDescription::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->first()
            : null;
    }
}
