<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Services\PortalSession;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Start or extend the hazard analysis of one of the open branch's products: the product must be linked
 * to that branch, and the chosen steps are standard step types appended to its process flow.
 */
class HazardAnalysisPrefillRequest extends FormRequest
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
        $branchProductIds = app(PortalSession::class)->currentBranch()?->products()->pluck('products.id')->all() ?? [];

        return [
            'product_id' => ['required', 'integer', Rule::in($branchProductIds)],
            'step_types' => ['nullable', 'array', 'max:50'],
            'step_types.*' => ['integer', 'distinct', Rule::exists('process_step_types', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'product_id' => __('hazards.fields.product'),
            'step_types' => __('hazards.fields.steps'),
            'step_types.*' => __('hazards.fields.step_type'),
        ];
    }

    /**
     * @return list<int>
     */
    public function stepTypeIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('step_types', [])));
    }
}
