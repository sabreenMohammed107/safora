<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\Allergen;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A company raw material: name, supplier and origin, the allergens it carries, storage and specification.
 */
class RawMaterialRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (route middleware: can:records.create / records.edit).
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
        return [
            'name' => ['required', 'string', 'max:150'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'origin' => ['nullable', 'string', 'max:100'],
            'allergens' => ['nullable', 'array'],
            'allergens.*' => ['distinct', Rule::enum(Allergen::class)],
            'storage_conditions' => ['nullable', 'string', 'max:255'],
            'specification' => ['nullable', 'string', 'max:2000'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('materials.fields.name'),
            'allergens' => __('materials.fields.allergens'),
            'allergens.*' => __('materials.fields.allergens'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function materialData(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;

        return [
            'name' => trim($this->string('name')->value()),
            'supplier' => $text('supplier'),
            'origin' => $text('origin'),
            'allergens' => array_map(fn (string $value): Allergen => Allergen::from($value), (array) $this->validated('allergens', [])),
            'storage_conditions' => $text('storage_conditions'),
            'specification' => $text('specification'),
            'active' => $this->boolean('active'),
        ];
    }
}
