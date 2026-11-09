<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\PackagingType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A company packaging material: what it is made of, food contact, closure, supplier and specification.
 */
class PackagingMaterialRequest extends FormRequest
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
            'material_type' => ['required', Rule::enum(PackagingType::class)],
            'food_contact' => ['boolean'],
            'closure_system' => ['nullable', 'string', 'max:150'],
            'supplier' => ['nullable', 'string', 'max:150'],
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
            'material_type' => __('materials.fields.material_type'),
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
            'material_type' => $this->enum('material_type', PackagingType::class),
            'food_contact' => $this->boolean('food_contact'),
            'closure_system' => $text('closure_system'),
            'supplier' => $text('supplier'),
            'specification' => $text('specification'),
            'active' => $this->boolean('active'),
        ];
    }
}
