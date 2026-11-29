<?php

declare(strict_types=1);

namespace App\Http\Requests\Agent;

use App\Enums\BillingCycle;
use App\Http\Requests\RegisterClientRequest;
use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * An agent adds a client with the registration form's fields plus the plan and billing cycle they ask for.
 * The password may be left empty (one is generated) and documents are optional; the client lands as
 * "pending" until an admin approves it.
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
            'plan_id' => ['required', Rule::exists('plans', 'id')->where('active', true)],
            'cycle' => ['required', Rule::enum(BillingCycle::class)],
        ];
    }

    public function newPassword(): ?string
    {
        return $this->filled('password') ? $this->string('password')->value() : null;
    }

    public function plan(): Plan
    {
        return Plan::query()->findOrFail($this->integer('plan_id'));
    }

    public function cycle(): BillingCycle
    {
        return $this->enum('cycle', BillingCycle::class);
    }
}
