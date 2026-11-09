<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\HazardGroup;
use App\Http\Requests\Concerns\ReadsTranslations;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A hazard of the library. The code is generated from the group on creation and never changes.
 */
class HazardRequest extends FormRequest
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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'group' => ['required', Rule::enum(HazardGroup::class)],
            ...self::translatedRules('name', max: 200),
            ...self::translatedRules('sub_type', false, 120),
            'source' => ['nullable', 'string', 'max:500'],
            'typical_severity' => ['nullable', 'integer', 'between:1,5'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'group' => __('hazards.fields.group'),
            'name.ar' => __('hazards.fields.name'),
            'typical_severity' => __('hazards.fields.typical_severity'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function hazardData(): array
    {
        return [
            'group' => $this->enum('group', HazardGroup::class),
            'name' => $this->localized('name'),
            'sub_type' => $this->localized('sub_type'),
            'source' => $this->filled('source') ? trim($this->string('source')->value()) : null,
            'typical_severity' => $this->filled('typical_severity') ? $this->integer('typical_severity') : null,
        ];
    }
}
