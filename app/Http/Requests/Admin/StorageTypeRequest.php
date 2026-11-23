<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\StorageType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A storage type (DRY, CHILLED…). The code is chosen on creation and never changes.
 */
class StorageTypeRequest extends FormRequest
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
        if ($this->filled('code')) {
            $this->merge(['code' => mb_strtoupper(trim((string) $this->input('code')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            ...self::translatedRules('name', max: 120),
            'sort_order' => ['nullable', 'integer', 'between:0,999'],
            'active' => ['boolean'],
        ];

        if (! $this->route('storageType') instanceof StorageType) {
            $rules['code'] = ['required', 'string', 'regex:/^[A-Z][A-Z0-9_]{1,31}$/', Rule::unique('storage_types', 'code')];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['code' => __('reference.fields.code'), 'name.ar' => __('reference.fields.name')];
    }

    /**
     * @return array<string, mixed>
     */
    public function storageTypeData(): array
    {
        return [
            'name' => $this->localized('name'),
            'sort_order' => $this->integer('sort_order'),
            'active' => $this->boolean('active'),
        ];
    }
}
