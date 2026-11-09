<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\ProcessFlow;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add a library hazard to a flow by hand: at one of that flow's steps, or to the whole process (no
 * step). A hazard already listed at that step is refused.
 */
class HazardAnalysisRowRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (route middleware: can:records.create).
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
            'hazard_id' => ['required', 'integer', Rule::exists('hazards', 'id')->whereNull('deleted_at')],
            'process_step_id' => ['nullable', 'integer', Rule::exists('process_steps', 'id')->where('process_flow_id', $this->flow()->id)],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $listed = $this->flow()->analyses()
                ->where('hazard_id', $this->integer('hazard_id'))
                ->where('process_step_id', $this->filled('process_step_id') ? $this->integer('process_step_id') : null)
                ->exists();

            if ($listed) {
                $validator->errors()->add('hazard_id', __('hazards.validation.duplicate_row'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'hazard_id' => __('hazards.fields.hazard'),
            'process_step_id' => __('hazards.fields.step'),
        ];
    }

    private function flow(): ProcessFlow
    {
        /** @var ProcessFlow */
        return $this->route('processFlow');
    }
}
