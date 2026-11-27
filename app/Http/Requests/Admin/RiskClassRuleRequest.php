<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\StageHazardClass;
use App\Models\RiskClassRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The whole set of S×L bands, saved at once. Bands may leave gaps (those scores stay manual) but may
 * not overlap.
 */
class RiskClassRuleRequest extends FormRequest
{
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
        return [
            'rules' => ['present', 'array', 'max:25'],
            'rules.*.min_score' => ['required', 'integer', 'between:1,'.RiskClassRule::MAX_SCORE],
            'rules.*.max_score' => ['required', 'integer', 'between:1,'.RiskClassRule::MAX_SCORE, 'gte:rules.*.min_score'],
            'rules.*.plan_class' => ['required', Rule::in([...array_column(StageHazardClass::cases(), 'value'), RiskClassRule::NONE])],
            'reclassify' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $bands = collect($this->bands())->sortBy('min_score')->values();

                foreach ($bands as $index => $band) {
                    $previous = $bands[$index - 1] ?? null;

                    if ($previous !== null && $band['min_score'] <= $previous['max_score']) {
                        $validator->errors()->add('rules', __('reference.risk_classes.overlap', [
                            'first' => $previous['min_score'].'–'.$previous['max_score'],
                            'second' => $band['min_score'].'–'.$band['max_score'],
                        ]));
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'rules.*.min_score' => __('reference.risk_classes.from'),
            'rules.*.max_score' => __('reference.risk_classes.to'),
            'rules.*.plan_class' => __('reference.fields.plan_class'),
        ];
    }

    /**
     * @return list<array{min_score: int, max_score: int, plan_class: ?StageHazardClass}>
     */
    public function bands(): array
    {
        return collect((array) $this->input('rules', []))
            ->map(fn (array $band): array => [
                'min_score' => (int) $band['min_score'],
                'max_score' => (int) $band['max_score'],
                'plan_class' => StageHazardClass::tryFrom((string) $band['plan_class']),
            ])
            ->sortBy('min_score')
            ->values()
            ->all();
    }
}
