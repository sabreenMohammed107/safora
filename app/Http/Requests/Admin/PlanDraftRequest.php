<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ReadsTranslations;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The product details of a draft plan (name, sector, storage type, batch code, activity, recall example), as on
 * the product form.
 */
class PlanDraftRequest extends FormRequest
{
    use ReadsTranslations;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['batch_code' => $this->filled('batch_code') ? strtoupper(trim((string) $this->input('batch_code'))) : null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...self::translatedRules('name', true, 200),
            'sector' => ['required', 'string', Rule::exists('sectors', 'key')],
            'storage' => ['required', 'string', Rule::exists('storage_types', 'code')],
            'batch_code' => ['nullable', 'regex:/^[A-Z0-9]{2,8}$/'],
            'activity' => ['nullable', 'string', 'max:120'],
            'recall_example' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array{name: array<string, string>, sector: string, storage: string, batch_code: ?string, activity: ?string, recall_example: ?string}
     */
    public function productData(): array
    {
        return [
            'name' => $this->localized('name'),
            'sector' => (string) $this->input('sector'),
            'storage' => (string) $this->input('storage'),
            'batch_code' => $this->input('batch_code'),
            'activity' => $this->filled('activity') ? trim((string) $this->input('activity')) : null,
            'recall_example' => $this->filled('recall_example') ? trim((string) $this->input('recall_example')) : null,
        ];
    }
}
