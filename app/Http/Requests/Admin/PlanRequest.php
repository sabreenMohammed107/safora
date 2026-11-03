<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\PlanModule;
use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edits one of the two plans (01_ADMIN.md §E "الخطط والأسعار"): prices, included branches,
 * extra-branch prices, optional limits (empty = unlimited) and modules. Modules inherited from
 * the included plan (ISO includes HACCP) are not submitted and need no row of their own.
 */
class PlanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (checked by route middleware).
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
        $money = ['required', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'];

        return [
            'name' => ['required', 'array'],
            'name.ar' => ['required', 'string', 'max:100'],
            'name.en' => ['required', 'string', 'max:100'],
            'price_monthly' => $money,
            'price_annual' => $money,
            'included_branches' => ['required', 'integer', 'min:1', 'max:1000'],
            'extra_branch_monthly' => $money,
            'extra_branch_annual' => $money,
            'max_sites' => ['nullable', 'integer', 'min:1', 'max:100000', 'gte:included_branches'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'modules' => [Rule::requiredIf($this->plan()->includes_plan_id === null), 'array'],
            'modules.*' => [Rule::enum(PlanModule::class)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function planData(): array
    {
        return [
            'name' => [
                'ar' => $this->string('name.ar')->trim()->value(),
                'en' => $this->string('name.en')->trim()->value(),
            ],
            ...$this->safe()->only(['price_monthly', 'price_annual', 'included_branches', 'extra_branch_monthly', 'extra_branch_annual']),
            'max_sites' => $this->filled('max_sites') ? $this->integer('max_sites') : null,
            'max_users' => $this->filled('max_users') ? $this->integer('max_users') : null,
        ];
    }

    /**
     * The plan's own modules: what was ticked, minus what the included plan already brings.
     *
     * @return list<PlanModule>
     */
    public function ownModules(): array
    {
        $inherited = $this->plan()->inheritedModules();

        return array_values(array_filter(
            array_map(fn (string $value): PlanModule => PlanModule::from($value), array_unique($this->input('modules', []))),
            fn (PlanModule $module): bool => ! in_array($module, $inherited, true),
        ));
    }

    private function plan(): Plan
    {
        return $this->route('plan');
    }
}
