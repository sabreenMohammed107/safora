<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\StageHazardClass;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\StageCriticalLimit;
use App\Services\Haccp\RiskClassifier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The plan-table dialog of a branch's product plan: a hazard's S, L, class and control measure, and its
 * default critical limit, saved together (as the admin plan table).
 */
class ProductPlanRowRequest extends FormRequest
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
        $operator = (string) $this->input('limit.operator');

        return [
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'likelihood' => ['nullable', 'integer', 'between:1,5'],
            'plan_class' => ['nullable', Rule::enum(StageHazardClass::class)],
            ...self::translatedRules('control_measure', false, 1000),
            'limit.operator' => ['nullable', Rule::in(StageCriticalLimit::OPERATORS)],
            'limit.target_value' => ['nullable', 'numeric', Rule::requiredIf(in_array($operator, ['>=', '<=', 'range'], true))],
            'limit.value2' => ['nullable', 'numeric', Rule::requiredIf($operator === 'range'), 'gte:limit.target_value'],
            'limit.unit' => ['nullable', 'string', 'max:32'],
            'limit.time_operator' => ['nullable', Rule::in(['>=', '<=', '<', '>'])],
            'limit.time_value' => ['nullable', 'numeric', 'min:0', Rule::requiredIf($this->filled('limit.time_operator'))],
            'limit.time_unit' => ['nullable', 'string', 'max:16'],
            ...self::translatedRules('limit.limit_text', false, 1000),
            ...self::translatedRules('limit.monitoring', false, 1000),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'severity' => __('reference.fields.severity'),
            'likelihood' => __('reference.fields.likelihood'),
            'limit.operator' => __('reference.limits.fields.operator'),
            'limit.target_value' => __('reference.limits.fields.target_value'),
            'limit.value2' => __('reference.limits.fields.value2'),
            'limit.time_value' => __('reference.limits.fields.time_value'),
        ];
    }

    /**
     * @return array{s: ?int, l: ?int, cls: ?string, measure: array<string, string>}
     */
    public function hazardValues(): array
    {
        $severity = $this->filled('severity') ? $this->integer('severity') : null;
        $likelihood = $this->filled('likelihood') ? $this->integer('likelihood') : null;

        return [
            's' => $severity,
            'l' => $likelihood,
            'cls' => app(RiskClassifier::class)->resolve($severity, $likelihood, $this->enum('plan_class', StageHazardClass::class))?->value,
            'measure' => $this->localized('control_measure'),
        ];
    }

    /**
     * The default limit's values, or null when the dialog left the limit empty.
     *
     * @return array<string, mixed>|null
     */
    public function limitValues(): ?array
    {
        $text = fn (string $field): ?string => $this->filled('limit.'.$field) ? trim((string) $this->input('limit.'.$field)) : null;
        $number = fn (string $field): ?float => $this->filled('limit.'.$field) ? (float) $this->input('limit.'.$field) : null;
        $operator = $text('operator');

        $values = [
            'op' => $operator,
            'v1' => $operator !== null && $operator !== 'Validated' ? $number('target_value') : null,
            'v2' => $operator === 'range' ? $number('value2') : null,
            'unit' => $text('unit'),
            'top' => $text('time_operator'),
            'tv' => $this->filled('limit.time_operator') ? $number('time_value') : null,
            'tu' => $text('time_unit'),
            'text' => $this->localized('limit.limit_text'),
            'mon' => $this->localized('limit.monitoring'),
        ];

        return array_filter($values, fn (mixed $value): bool => $value !== null && $value !== []) === [] ? null : $values;
    }
}
