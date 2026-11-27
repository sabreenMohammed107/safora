<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Http\Requests\Concerns\ReadsTranslations;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A stage of a branch's product plan: its name, whether it applies only sometimes, and (when added)
 * the stage it follows.
 */
class ProductPlanStageRequest extends FormRequest
{
    use ReadsTranslations;

    /**
     * Determine if the user is authorized to make this request (route middleware: can:haccp_plans.manage).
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
            ...self::translatedRules('name', true, 200),
            'is_conditional' => ['boolean'],
            'after' => ['nullable', 'string', 'max:24'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name.ar' => __('reference.fields.stage_name')];
    }

    /**
     * @return array<string, string>
     */
    public function name(): array
    {
        return $this->localized('name');
    }
}
