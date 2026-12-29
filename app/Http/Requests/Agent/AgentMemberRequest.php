<?php

declare(strict_types=1);

namespace App\Http\Requests\Agent;

use App\Models\Agent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new member of the signed-in agent's team (route `agent.main`). The password is generated and
 * temporary, so the member sets their own at first sign-in.
 */
class AgentMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique(Agent::class, 'email')],
            'phone' => ['nullable', 'string', 'max:32'],
            'locale' => ['required', Rule::in(array_keys(config('safora.locales')))],
        ];
    }

    /**
     * @return array{name: string, email: string, phone: ?string, locale: string}
     */
    public function memberData(): array
    {
        return $this->safe()->only(['name', 'name_en', 'email', 'phone', 'locale']);
    }
}
