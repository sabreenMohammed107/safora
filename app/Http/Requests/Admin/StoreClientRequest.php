<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\BillingCycle;
use App\Http\Requests\RegisterClientRequest;
use App\Models\Agent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * An admin adds a client from the client center with the same data as the public registration form.
 * The password may be left empty (one is generated) and documents are optional; the client still
 * lands as "pending" for review. Access is gated by the route's `can:clients.create`.
 */
class StoreClientRequest extends RegisterClientRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'documents' => ['nullable', 'array', 'max:'.self::MAX_DOCUMENTS],
            'agent_id' => ['nullable', Rule::exists('agents', 'id')->where('active', true)->whereNull('parent_id')],
            // The admin chooses the plan and cycle on approval.
            'plan_id' => ['nullable'],
            'cycle' => ['nullable', Rule::enum(BillingCycle::class)],
        ];
    }

    /**
     * The agent the admin registers this client for (optional; the client then belongs to that agent).
     */
    public function agent(): ?Agent
    {
        return $this->filled('agent_id') ? Agent::query()->main()->find($this->integer('agent_id')) : null;
    }

    public function newPassword(): ?string
    {
        return $this->filled('password') ? $this->string('password')->value() : null;
    }
}
