<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\StageHazardClass;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\StageCriticalLimit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One item of a draft plan edited by hand on the draft page: a stage, a hazard or a limit. Each form posts only
 * its own fields; every field is optional here and PlanDraftBuilder applies the ones of the item's kind.
 */
class PlanDraftItemRequest extends FormRequest
{
    use ReadsTranslations;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name.ar' => ['sometimes', 'required', 'string', 'max:200'],
            'name.en' => ['nullable', 'string', 'max:200'],
            'is_conditional' => ['sometimes', 'boolean'],

            'severity' => ['nullable', 'integer', 'between:1,5'],
            'likelihood' => ['nullable', 'integer', 'between:1,5'],
            'plan_class' => ['nullable', Rule::enum(StageHazardClass::class)],
            'control_measure.ar' => ['nullable', 'string', 'max:1000'],

            'operator' => ['nullable', Rule::in(StageCriticalLimit::OPERATORS)],
            'target_value' => ['nullable', 'numeric'],
            'value2' => ['nullable', 'numeric', 'required_if:operator,range'],
            'unit' => ['nullable', 'string', 'max:20'],
            'time_operator' => ['nullable', Rule::in(['>=', '<=', '<', '>'])],
            'time_value' => ['nullable', 'numeric'],
            'time_unit' => ['nullable', 'string', 'max:20'],
            'limit_text.ar' => ['nullable', 'string', 'max:1000'],
            'monitoring.ar' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function stageName(): array
    {
        return $this->localized('name');
    }

    /**
     * @return array{0: ?int, 1: ?int, 2: ?string, 3: ?string} severity, likelihood, class, control measure
     */
    public function hazardData(): array
    {
        return [
            $this->filled('severity') ? (int) $this->input('severity') : null,
            $this->filled('likelihood') ? (int) $this->input('likelihood') : null,
            $this->filled('plan_class') ? (string) $this->input('plan_class') : null,
            trim((string) $this->input('control_measure.ar')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function limitData(): array
    {
        $number = fn (string $field): ?float => $this->filled($field) ? (float) $this->input($field) : null;
        $text = fn (string $field): ?string => $this->filled($field) ? trim((string) $this->input($field)) : null;

        return [
            'operator' => $text('operator'),
            'target_value' => $number('target_value'),
            'value2' => $number('value2'),
            'unit' => $text('unit'),
            'time_operator' => $text('time_operator'),
            'time_value' => $number('time_value'),
            'time_unit' => $text('time_unit'),
            'limit_text' => $this->localized('limit_text'),
            'monitoring' => $this->localized('monitoring'),
        ];
    }
}
