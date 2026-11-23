<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ReadsTranslations;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A food sector of the reference library. Its key (SEC-…) is generated on creation and never changes.
 */
class SectorRequest extends FormRequest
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
            ...self::translatedRules('name', max: 120),
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name.ar' => __('reference.fields.name')];
    }

    /**
     * @return array{name: array<string, string>, active: bool}
     */
    public function sectorData(): array
    {
        return ['name' => $this->localized('name'), 'active' => $this->boolean('active')];
    }
}
