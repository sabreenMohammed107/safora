<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\HaccpPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The control plan of one CCP / OPRP: a library limit or a typed one, monitoring, the responsible team
 * member (of the plan's branch), corrective action, verification and records.
 */
class HaccpPlanControlRequest extends FormRequest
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
        /** @var HaccpPlan $plan */
        $plan = $this->route('haccpPlan');

        return [
            'critical_limit_id' => ['nullable', 'integer', Rule::exists('haccp_critical_limits', 'id')->whereNull('deleted_at')],
            'limit_text' => ['nullable', 'string', 'max:500'],
            'monitoring_what' => ['nullable', 'string', 'max:500'],
            'monitoring_how' => ['nullable', 'string', 'max:500'],
            'monitoring_frequency' => ['nullable', 'string', 'max:120'],
            'responsible_member_id' => ['nullable', 'integer', Rule::exists('haccp_team_members', 'id')->where('branch_id', $plan->branch_id)],
            'corrective_action' => ['nullable', 'string', 'max:2000'],
            'verification' => ['nullable', 'string', 'max:2000'],
            'records' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'critical_limit_id' => __('haccp_plan.fields.critical_limit'),
            'responsible_member_id' => __('haccp_plan.fields.responsible'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function controlData(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;

        return [
            'critical_limit_id' => $this->filled('critical_limit_id') ? $this->integer('critical_limit_id') : null,
            'responsible_member_id' => $this->filled('responsible_member_id') ? $this->integer('responsible_member_id') : null,
            ...collect(['limit_text', 'monitoring_what', 'monitoring_how', 'monitoring_frequency', 'corrective_action', 'verification', 'records'])
                ->mapWithKeys(fn (string $key): array => [$key => $text($key)])->all(),
        ];
    }
}
