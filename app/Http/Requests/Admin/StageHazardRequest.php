<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\StageHazardClass;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\ProductStage;
use App\Models\StageHazard;
use App\Services\Haccp\RiskClassifier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A general hazard expected at a product stage, with its default S×L and control class.
 */
class StageHazardRequest extends FormRequest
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
        /** @var ProductStage $stage */
        $stage = $this->route('stage');
        $stageHazard = $this->route('hazard');

        return [
            'general_hazard_id' => [
                'required', 'integer', Rule::exists('general_hazards', 'id'),
                Rule::unique('stage_hazards', 'general_hazard_id')->where('stage_id', $stage->id)->ignore($stageHazard instanceof StageHazard ? $stageHazard->id : null),
            ],
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'likelihood' => ['nullable', 'integer', 'between:1,5'],
            'plan_class' => ['nullable', Rule::enum(StageHazardClass::class)],
            ...self::translatedRules('control_measure', false, 1000),
            ...self::translatedRules('justification', false, 1000),
            'ccp_candidate' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'general_hazard_id' => __('reference.fields.hazard'),
            'severity' => __('reference.fields.severity'),
            'likelihood' => __('reference.fields.likelihood'),
            'plan_class' => __('reference.fields.plan_class'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function stageHazardData(): array
    {
        $severity = $this->filled('severity') ? $this->integer('severity') : null;
        $likelihood = $this->filled('likelihood') ? $this->integer('likelihood') : null;

        return [
            'general_hazard_id' => $this->integer('general_hazard_id'),
            'severity' => $severity,
            'likelihood' => $likelihood,
            'plan_class' => app(RiskClassifier::class)->resolve($severity, $likelihood, $this->enum('plan_class', StageHazardClass::class)),
            'control_measure' => $this->localized('control_measure') ?: null,
            'justification' => $this->localized('justification') ?: null,
            'ccp_candidate' => $this->boolean('ccp_candidate'),
        ];
    }
}
