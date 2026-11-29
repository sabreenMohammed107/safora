<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\RegisterClientRequest;
use Illuminate\Contracts\Validation\ValidationRule;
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
        ];
    }

    public function newPassword(): ?string
    {
        return $this->filled('password') ? $this->string('password')->value() : null;
    }
}
