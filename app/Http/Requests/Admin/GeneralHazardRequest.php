<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\HazardGroup;
use App\Http\Requests\Concerns\ReadsTranslations;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A general hazard (LH-…) and the Saudi register hazards (HZ-…) it covers. The code is generated on creation.
 */
class GeneralHazardRequest extends FormRequest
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
            'group' => ['nullable', Rule::enum(HazardGroup::class)],
            ...self::translatedRules('name', max: 200),
            'saudi_hazards' => ['array'],
            'saudi_hazards.*' => ['integer', 'distinct', Rule::exists('hazards', 'id')->whereNull('deleted_at')],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['group' => __('reference.fields.group'), 'name.ar' => __('reference.fields.name')];
    }

    /**
     * @return array<string, mixed>
     */
    public function hazardData(): array
    {
        return [
            'group' => $this->enum('group', HazardGroup::class),
            'name' => $this->localized('name'),
            'active' => $this->boolean('active'),
        ];
    }

    /**
     * @return list<int>
     */
    public function saudiHazardIds(): array
    {
        return array_values(array_map('intval', (array) $this->input('saudi_hazards', [])));
    }
}
