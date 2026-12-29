<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A health certificate (or its renewal): number, issuer, dates and an optional scan. No medical details.
 */
class HealthCertificateRequest extends FormRequest
{
    public const string MIMES = 'pdf,jpg,jpeg,png,webp';

    public const int MAX_KB = 5120;

    /** Its own error bag: the profile page also holds the training dialog. */
    protected $errorBag = 'certificate';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'number' => ['required', 'string', 'max:64'],
            'issuer' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
            'expires_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'mimes:'.self::MIMES, 'max:'.self::MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'number' => __('employees.fields.certificate_number'),
            'issuer' => __('employees.fields.issuer'),
            'issued_on' => __('employees.fields.issued_on'),
            'expires_on' => __('employees.fields.expires_on'),
            'notes' => __('employees.fields.notes'),
            'file' => __('employees.fields.file'),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function certificateData(): array
    {
        return [
            'number' => trim($this->string('number')->value()),
            'issuer' => $this->filled('issuer') ? trim($this->string('issuer')->value()) : null,
            'issued_on' => $this->filled('issued_on') ? $this->string('issued_on')->value() : null,
            'expires_on' => $this->string('expires_on')->value(),
            'notes' => $this->filled('notes') ? trim($this->string('notes')->value()) : null,
        ];
    }
}
