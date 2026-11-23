<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ReadsTranslations;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A catalog product (a HACCP plan) with exactly one sector and one storage type. Its stages are edited on its page. The code is generated on creation.
 */
class ProductRequest extends FormRequest
{
    use ReadsTranslations;

    /**
     * Determine if the user is authorized to make this request (route middleware: can:haccp.manage).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Codes are stored in capitals.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('batch_code')) {
            $this->merge(['batch_code' => mb_strtoupper(trim((string) $this->input('batch_code')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...self::translatedRules('name', max: 200),
            'sector_id' => ['required', 'integer', 'exists:sectors,id'],
            'storage_type_id' => ['required', 'integer', 'exists:storage_types,id'],
            'batch_code' => ['nullable', 'string', 'regex:/^[A-Z0-9]{2,8}$/'],
            ...self::translatedRules('activity', false, 120),
            ...self::translatedRules('recall_example', false, 500),
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name.ar' => __('reference.fields.name'),
            'sector_id' => __('reference.fields.sector'),
            'storage_type_id' => __('reference.fields.storage_type'),
            'batch_code' => __('reference.fields.batch_code'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function productData(): array
    {
        return [
            'name' => $this->localized('name'),
            'sector_id' => $this->integer('sector_id'),
            'storage_type_id' => $this->integer('storage_type_id'),
            'batch_code' => $this->filled('batch_code') ? $this->string('batch_code')->trim()->value() : null,
            'activity' => $this->localized('activity') ?: null,
            'recall_example' => $this->localized('recall_example') ?: null,
            'active' => $this->boolean('active'),
        ];
    }
}
