<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\StageHazardClass;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\StageCriticalLimit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A critical limit (or an alternative on the same card) of a hazard in a branch's product plan.
 */
class ProductPlanLimitRequest extends FormRequest
{
    use ReadsTranslations;

    /** Bilingual inputs → plan slice keys. */
    private const array TEXTS = [
        'option_label' => 'label', 'limit_text' => 'text', 'monitoring' => 'mon',
        'responsible' => 'resp', 'correction' => 'corr', 'verification' => 'ver',
    ];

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
        $rules = [
            'control_class' => ['nullable', Rule::enum(StageHazardClass::class)],
            'operator' => ['nullable', Rule::in(StageCriticalLimit::OPERATORS)],
            'target_value' => ['nullable', 'numeric', Rule::requiredIf(fn (): bool => in_array($this->input('operator'), ['>=', '<=', 'range'], true))],
            'value2' => ['nullable', 'numeric', Rule::requiredIf(fn (): bool => $this->input('operator') === 'range'), 'gte:target_value'],
            'unit' => ['nullable', 'string', 'max:32'],
            'time_operator' => ['nullable', Rule::in(['>=', '<=', '<', '>'])],
            'time_value' => ['nullable', 'numeric', 'min:0', Rule::requiredIf(fn (): bool => $this->filled('time_operator'))],
            'time_unit' => ['nullable', 'string', 'max:16'],
            'is_default' => ['boolean'],
        ];

        foreach (array_keys(self::TEXTS) as $field) {
            $rules = [...$rules, ...self::translatedRules($field, false, 1000)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'operator' => __('reference.limits.fields.operator'),
            'target_value' => __('reference.limits.fields.target_value'),
            'value2' => __('reference.limits.fields.value2'),
            'time_value' => __('reference.limits.fields.time_value'),
        ];
    }

    /**
     * The limit as plan slice values.
     *
     * @return array<string, mixed>
     */
    public function limitValues(): array
    {
        $text = fn (string $field): ?string => $this->filled($field) ? trim($this->string($field)->value()) : null;
        $number = fn (string $field): ?float => $this->filled($field) ? (float) $this->input($field) : null;
        $operator = $text('operator');

        $values = [
            'cls' => $this->enum('control_class', StageHazardClass::class)?->value,
            'op' => $operator,
            'v1' => $operator !== null && $operator !== 'Validated' ? $number('target_value') : null,
            'v2' => $operator === 'range' ? $number('value2') : null,
            'unit' => $text('unit'),
            'top' => $text('time_operator'),
            'tv' => $this->filled('time_operator') ? $number('time_value') : null,
            'tu' => $text('time_unit'),
            'def' => $this->boolean('is_default'),
        ];

        foreach (self::TEXTS as $field => $key) {
            $values[$key] = $this->localized($field);
        }

        return $values;
    }
}
