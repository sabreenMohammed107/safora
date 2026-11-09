<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A step of a process flow: name, optional standard step type, what enters and leaves it, and an
 * optional rework loop back to another step of the same flow (not itself).
 */
class ProcessStepRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (route middleware: can:records.create / records.edit).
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
        /** @var ProcessFlow $flow */
        $flow = $this->route('processFlow');
        $step = $this->route('processStep');

        return [
            'name' => ['required', 'string', 'max:150'],
            'step_type_id' => ['nullable', 'integer', Rule::exists('process_step_types', 'id')],
            'description' => ['nullable', 'string', 'max:1000'],
            'inputs' => ['nullable', 'string', 'max:1000'],
            'outputs' => ['nullable', 'string', 'max:1000'],
            'rework_to_step_id' => [
                'nullable', 'integer',
                Rule::exists('process_steps', 'id')->where('process_flow_id', $flow->id),
                ...($step instanceof ProcessStep ? [Rule::notIn([$step->id])] : []),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('flows.fields.name'),
            'step_type_id' => __('flows.fields.step_type'),
            'rework_to_step_id' => __('flows.fields.rework_to'),
        ];
    }

    /**
     * The step as stored; a typed name is kept for both languages.
     *
     * @return array<string, mixed>
     */
    public function stepData(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;
        $name = trim($this->string('name')->value());

        return [
            'name' => ['ar' => $name, 'en' => $name],
            'step_type_id' => $this->filled('step_type_id') ? $this->integer('step_type_id') : null,
            'description' => $text('description'),
            'inputs' => $text('inputs'),
            'outputs' => $text('outputs'),
            'rework_to_step_id' => $this->filled('rework_to_step_id') ? $this->integer('rework_to_step_id') : null,
        ];
    }
}
