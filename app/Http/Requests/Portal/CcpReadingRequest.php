<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A monitoring reading: a measured value and/or an observation, when it was taken (default now), and
 * the corrective action when the reading is outside the limit (checked by the controller).
 */
class CcpReadingRequest extends FormRequest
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
            'value' => ['nullable', 'required_without:observation', 'numeric', 'between:-99999999,99999999'],
            'observation' => ['nullable', 'string', 'max:255'],
            'corrective_action' => ['nullable', 'string', 'max:2000'],
            'recorded_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'value' => __('haccp_plan.readings.value'),
            'observation' => __('haccp_plan.readings.observation'),
            'corrective_action' => __('haccp_plan.fields.corrective_action'),
            'recorded_at' => __('haccp_plan.readings.recorded_at'),
        ];
    }
}
