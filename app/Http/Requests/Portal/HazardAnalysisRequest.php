<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Services\Haccp\LibrarySchema;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The HACCP team's assessment of one hazard: severity and likelihood (1–5), control measures, and
 * the decision CCP / OPRP / PRP with its justification.
 */
class HazardAnalysisRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (route middleware: can:records.edit).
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
            'severity' => ['nullable', 'integer', 'between:1,5'],
            'likelihood' => ['nullable', 'integer', 'between:1,5'],
            'control_measures' => ['nullable', 'string', 'max:2000'],
            'decision' => ['nullable', Rule::in(LibrarySchema::CONTROL_OUTCOMES)],
            'justification' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'severity' => __('hazards.fields.severity'),
            'likelihood' => __('hazards.fields.likelihood'),
            'control_measures' => __('hazards.fields.control_measures'),
            'decision' => __('hazards.fields.decision'),
            'justification' => __('hazards.fields.justification'),
        ];
    }

    /**
     * @return array{severity: ?int, likelihood: ?int, control_measures: ?string, decision: ?string, justification: ?string}
     */
    public function assessment(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;

        return [
            'severity' => $this->filled('severity') ? $this->integer('severity') : null,
            'likelihood' => $this->filled('likelihood') ? $this->integer('likelihood') : null,
            'control_measures' => $text('control_measures'),
            'decision' => $text('decision'),
            'justification' => $text('justification'),
        ];
    }
}
