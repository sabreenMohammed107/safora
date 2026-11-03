<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ProgramStatus;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\HaccpCriticalLimit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A critical limit. Comparisons need a value; a range or transition needs both values; a validated
 * process needs none (its statement says what was validated).
 */
class CriticalLimitRequest extends FormRequest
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
        $needsTwoValues = in_array($this->input('operator'), ['range', 'transition'], true);

        return [
            'sector' => ['required', 'string', 'max:64'],
            ...self::translatedRules('product'),
            ...self::translatedRules('step'),
            'control_class' => ['required', 'string', 'max:32'],
            ...self::translatedRules('parameter', max: 120),
            'operator' => ['required', Rule::in(HaccpCriticalLimit::OPERATORS)],
            'value_min' => [Rule::requiredIf($this->input('operator') !== 'validated'), 'nullable', 'numeric', 'between:-99999999,99999999'],
            'value_max' => [Rule::requiredIf($needsTwoValues), 'nullable', 'numeric', 'between:-99999999,99999999'],
            'unit' => ['nullable', 'string', 'max:32'],
            'time_value' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'time_unit' => ['nullable', 'required_with:time_value', Rule::in(['s', 'min', 'h', 'day'])],
            'hazard_class' => ['nullable', Rule::in(['B', 'C', 'P', 'A'])],
            'hazard_code' => ['nullable', 'string', 'max:16'],
            ...self::translatedRules('hazard_name', false, 120),
            ...self::translatedRules('critical_text', max: 1000),
            ...self::translatedRules('note', false, 1000),
            'reference' => ['nullable', 'string', 'max:500'],
            'effective' => ['nullable', 'string', 'max:255'],
            'validation_required' => ['boolean'],
            'auto_use' => ['nullable', 'string', 'max:100'],
            'source_url' => ['nullable', 'url:https,http', 'max:500'],
            'status' => ['required', Rule::enum(ProgramStatus::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function limitData(): array
    {
        $operator = $this->string('operator')->value();

        return [
            ...$this->safe()->only(['sector', 'control_class', 'operator', 'unit', 'hazard_class', 'hazard_code', 'reference', 'effective', 'auto_use', 'source_url']),
            'product' => $this->localized('product'),
            'step' => $this->localized('step'),
            'parameter' => $this->localized('parameter'),
            'hazard_name' => $this->localized('hazard_name'),
            'critical_text' => $this->localized('critical_text'),
            'note' => $this->localized('note'),
            'value_min' => $operator === 'validated' ? null : $this->input('value_min'),
            'value_max' => in_array($operator, ['range', 'transition', '<=', '>='], true) && $this->filled('value_max') ? $this->input('value_max') : null,
            'time_value' => $this->filled('time_value') ? $this->input('time_value') : null,
            'time_unit' => $this->filled('time_value') ? $this->input('time_unit') : null,
            'validation_required' => $this->boolean('validation_required'),
            'status' => $this->enum('status', ProgramStatus::class),
        ];
    }
}
