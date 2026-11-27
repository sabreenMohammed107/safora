<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\StageHazardClass;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\Product;
use App\Services\Haccp\ProductPlans;
use App\Services\Haccp\RiskClassifier;
use App\Services\PortalSession;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A hazard at a stage of a branch's product plan. A general hazard appears once per stage; the class
 * comes from S×L when a risk band covers the score, else from the form.
 */
class ProductPlanHazardRequest extends FormRequest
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
            'hazard' => ['required', 'string', Rule::exists('general_hazards', 'code')->where('active', true)],
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'likelihood' => ['nullable', 'integer', 'between:1,5'],
            'plan_class' => ['nullable', Rule::enum(StageHazardClass::class)],
            ...self::translatedRules('control_measure', false, 1000),
            ...self::translatedRules('justification', false, 1000),
            'ccp_candidate' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var Product $product */
            $product = $this->route('planProduct');
            $branch = app(PortalSession::class)->currentBranch();
            $stage = (string) $this->route('stage');
            $current = $this->route('hazard');
            $chosen = $this->string('hazard')->value();

            if ($branch === null || $validator->errors()->has('hazard') || $chosen === $current) {
                return;
            }

            if (app(ProductPlans::class)->plan($branch, $product)->hazard($stage, $chosen) !== null) {
                $validator->errors()->add('hazard', __('product_plans.hazards.duplicate'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'hazard' => __('reference.fields.hazard'),
            'severity' => __('reference.fields.severity'),
            'likelihood' => __('reference.fields.likelihood'),
            'plan_class' => __('reference.fields.plan_class'),
        ];
    }

    /**
     * The hazard as a plan row (without its stage).
     *
     * @return array{hazard: string, s: ?int, l: ?int, cls: ?string, measure: array<string, string>, just: array<string, string>, cand: bool}
     */
    public function hazardValues(): array
    {
        $severity = $this->filled('severity') ? $this->integer('severity') : null;
        $likelihood = $this->filled('likelihood') ? $this->integer('likelihood') : null;

        return [
            'hazard' => $this->string('hazard')->value(),
            's' => $severity,
            'l' => $likelihood,
            'cls' => app(RiskClassifier::class)->resolve($severity, $likelihood, $this->enum('plan_class', StageHazardClass::class))?->value,
            'measure' => $this->localized('control_measure'),
            'just' => $this->localized('justification'),
            'cand' => $this->boolean('ccp_candidate'),
        ];
    }
}
