<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Agent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Create or update an agent (`can:agents.manage` on the route). A password left empty on create is
 * generated; passwords set here are temporary, so the agent chooses their own at first sign-in.
 */
class AgentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('agents', 'email')->ignore($this->agent())],
            'phone' => ['nullable', 'string', 'max:32'],
            'city' => ['nullable', 'string', 'max:255'],
            'city_en' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'locale' => ['required', Rule::in(array_keys(config('safora.locales')))],
            'active' => ['boolean'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array{name: string, email: string, phone: ?string, city: ?string, notes: ?string, locale: string, active: bool}
     */
    public function agentData(): array
    {
        return [
            ...$this->safe()->only(['name', 'name_en', 'email', 'phone', 'city', 'city_en', 'notes', 'locale']),
            'active' => $this->boolean('active', true),
        ];
    }

    public function newPassword(): ?string
    {
        return $this->filled('password') ? $this->string('password')->value() : null;
    }

    private function agent(): ?Agent
    {
        $agent = $this->route('agent');

        return $agent instanceof Agent ? $agent : null;
    }
}
