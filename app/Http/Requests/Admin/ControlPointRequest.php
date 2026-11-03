<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ControlClass;
use App\Enums\ProgramStatus;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanRef;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A CCP / OPRP. Approval gates (prototype GATES): a point can only be made active once the actual flow
 * diagram is confirmed, a CCP has a linked critical limit, and the limit is scientifically validated
 * whenever that limit requires validation.
 */
class ControlPointRequest extends FormRequest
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
        $rules = [
            'control_class' => ['required', Rule::enum(ControlClass::class)],
            'critical_limit_id' => ['nullable', Rule::exists('haccp_critical_limits', 'id')->whereNull('deleted_at')],
            ...self::translatedRules('step', max: 200),
            'hazard_code' => ['nullable', Rule::in(array_column(HaccpPlanRef::rows('hazards'), 'code'))],
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'likelihood' => ['nullable', 'integer', 'between:1,5'],
            'decision' => ['nullable', 'array'],
            'flow_confirmed' => ['boolean'],
            'limit_validated' => ['boolean'],
            'status' => ['required', Rule::enum(ProgramStatus::class)],
        ];

        foreach (HaccpControlPoint::DECISION_KEYS as $key) {
            $rules['decision.'.$key] = ['nullable', Rule::in(['yes', 'no'])];
        }

        foreach (HaccpControlPoint::MONITORING_KEYS as $key) {
            $rules += self::translatedRules('monitoring.'.$key, false, 1000);
        }

        return $rules;
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->enum('status', ProgramStatus::class) !== ProgramStatus::Active) {
                return;
            }

            $limit = $this->filled('critical_limit_id') ? HaccpCriticalLimit::find($this->integer('critical_limit_id')) : null;

            if ($this->enum('control_class', ControlClass::class) === ControlClass::Ccp && $limit === null) {
                $validator->errors()->add('critical_limit_id', __('library.points.gates.ccp_needs_limit'));
            }

            if (! $this->boolean('flow_confirmed')) {
                $validator->errors()->add('flow_confirmed', __('library.points.gates.flow'));
            }

            if ($limit?->validation_required && ! $this->boolean('limit_validated')) {
                $validator->errors()->add('limit_validated', __('library.points.gates.validation'));
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function pointData(): array
    {
        $decision = collect(HaccpControlPoint::DECISION_KEYS)
            ->filter(fn (string $key): bool => $this->filled('decision.'.$key))
            ->mapWithKeys(fn (string $key): array => [$key => $this->input('decision.'.$key) === 'yes'])
            ->all();

        $monitoring = collect(HaccpControlPoint::MONITORING_KEYS)
            ->mapWithKeys(fn (string $key): array => [$key => [
                'ar' => trim((string) $this->input('monitoring.'.$key.'.ar')),
                'en' => trim((string) $this->input('monitoring.'.$key.'.en')),
            ]])
            ->all();

        return [
            'control_class' => $this->enum('control_class', ControlClass::class),
            'critical_limit_id' => $this->filled('critical_limit_id') ? $this->integer('critical_limit_id') : null,
            'step' => $this->localized('step'),
            'hazard_code' => $this->input('hazard_code') ?: null,
            'severity' => $this->filled('severity') ? $this->integer('severity') : null,
            'likelihood' => $this->filled('likelihood') ? $this->integer('likelihood') : null,
            'decision' => $decision,
            'monitoring' => $monitoring,
            'flow_confirmed' => $this->boolean('flow_confirmed'),
            'limit_validated' => $this->boolean('limit_validated'),
            'status' => $this->enum('status', ProgramStatus::class),
        ];
    }
}
