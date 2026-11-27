<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\StageHazardClass;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\StageCriticalLimit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A critical (or operational) limit option for a hazard at a product stage.
 */
class StageCriticalLimitRequest extends FormRequest
{
    use ReadsTranslations;

    /** @var list<string> */
    private const array TEXTS = ['option_label', 'parameter', 'limit_text', 'monitoring', 'responsible', 'correction', 'verification'];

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
        $rules = [
            'control_class' => ['nullable', Rule::enum(StageHazardClass::class)],
            'operator' => ['nullable', Rule::in(StageCriticalLimit::OPERATORS)],
            'target_value' => ['nullable', 'numeric', Rule::requiredIf(fn (): bool => in_array($this->input('operator'), ['>=', '<=', 'range'], true))],
            // A range needs its upper value; a maximum (≤) may carry a short tolerance above it.
            'value2' => match ($this->input('operator')) {
                'range' => ['required', 'numeric', 'gte:target_value'],
                '<=' => ['nullable', 'numeric', 'gt:target_value'],
                default => ['nullable', 'numeric'],
            },
            'unit' => ['nullable', 'string', 'max:32'],
            'time_operator' => ['nullable', Rule::in(['>=', '<=', '<', '>'])],
            'time_value' => ['nullable', 'numeric', 'min:0', Rule::requiredIf(fn (): bool => $this->filled('time_operator'))],
            'time_unit' => ['nullable', 'string', 'max:16'],
            'deviation_rule' => ['nullable', 'string', 'max:120'],
            'ref_code' => ['nullable', 'string', 'max:32'],
            'is_default' => ['boolean'],
        ];

        foreach (self::TEXTS as $field) {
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
     * @return array<string, mixed>
     */
    public function limitData(): array
    {
        $text = fn (string $field): ?string => $this->filled($field) ? trim($this->string($field)->value()) : null;
        $number = fn (string $field): ?float => $this->filled($field) ? (float) $this->input($field) : null;

        $data = [
            'control_class' => $this->enum('control_class', StageHazardClass::class),
            'operator' => $text('operator'),
            'target_value' => $number('target_value'),
            'value2' => in_array($this->input('operator'), ['range', '<='], true) ? $number('value2') : null,
            'unit' => $text('unit'),
            'time_operator' => $text('time_operator'),
            'time_value' => $this->filled('time_operator') ? $number('time_value') : null,
            'time_unit' => $text('time_unit'),
            'deviation_rule' => $text('deviation_rule'),
            'ref_code' => $text('ref_code'),
            'is_default' => $this->boolean('is_default'),
        ];

        foreach (self::TEXTS as $field) {
            $data[$field] = $this->localized($field) ?: null;
        }

        return $data;
    }
}
