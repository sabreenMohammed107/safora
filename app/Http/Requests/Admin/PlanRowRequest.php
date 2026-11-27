<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\StageHazardClass;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\StageCriticalLimit;
use App\Services\Haccp\RiskClassifier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One row of a HACCP plan table: a hazard at a stage (S, L, class, control measure) and its critical
 * limit (the default option), saved together from the plan table's edit dialog.
 */
class PlanRowRequest extends FormRequest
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
     * @return array<string, mixed>
     */
    public function hazardData(): array
    {
        $severity = $this->filled('severity') ? $this->integer('severity') : null;
        $likelihood = $this->filled('likelihood') ? $this->integer('likelihood') : null;

        return [
            'severity' => $severity,
            'likelihood' => $likelihood,
            'plan_class' => app(RiskClassifier::class)->resolve($severity, $likelihood, $this->enum('plan_class', StageHazardClass::class)),
            'control_measure' => $this->localized('control_measure') ?: null,
        ];
    }

    /**
     * The limit fields, or null when the dialog left the limit empty.
     *
     * @return array<string, mixed>|null
     */
    public function limitData(): ?array
    {
        $text = fn (string $field): ?string => $this->filled('limit.'.$field) ? trim((string) $this->input('limit.'.$field)) : null;
        $number = fn (string $field): ?float => $this->filled('limit.'.$field) ? (float) $this->input('limit.'.$field) : null;
        $operator = $text('operator');

        $data = [
            'operator' => $operator,
            'target_value' => $operator !== null && $operator !== 'Validated' ? $number('target_value') : null,
            'value2' => $operator === 'range' ? $number('value2') : null,
            'unit' => $text('unit'),
            'time_operator' => $text('time_operator'),
            'time_value' => $this->filled('limit.time_operator') ? $number('time_value') : null,
            'time_unit' => $text('time_unit'),
            'limit_text' => $this->localized('limit.limit_text') ?: null,
            'monitoring' => $this->localized('limit.monitoring') ?: null,
        ];

        return array_filter($data, fn (mixed $value): bool => $value !== null) === [] ? null : $data;
    }
}
