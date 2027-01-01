<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\EmployeeCategory;
use App\Models\ClientUser;
use App\Models\Employee;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An employee of the open branch (route middleware: can:employees.manage). On creation the first health
 * certificate may be entered too (all its fields together, or none).
 */
class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var ClientUser $user */
        $user = $this->user();
        $creating = ! $this->route('employee') instanceof Employee;

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'job_title_en' => ['nullable', 'string', 'max:120'],
            'category' => ['required', Rule::enum(EmployeeCategory::class)],
            'handles_food' => ['boolean'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{5,32}$/'],
            'national_id' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]{5,20}$/'],
            'hired_on' => ['nullable', 'date', 'before_or_equal:today'],
            'client_user_id' => ['nullable', 'integer', Rule::exists('client_users', 'id')->where('client_id', $user->client_id)->whereNull('admin_id')->whereNull('agent_id')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];

        if ($creating) {
            $rules += [
                'certificate.number' => ['nullable', 'required_with:certificate.expires_on', 'string', 'max:64'],
                'certificate.issuer' => ['nullable', 'string', 'max:120'],
                'certificate.issued_on' => ['nullable', 'date', 'before_or_equal:today'],
                'certificate.expires_on' => ['nullable', 'required_with:certificate.number', 'date', 'after_or_equal:certificate.issued_on'],
                'certificate_file' => ['nullable', 'file', 'mimes:'.HealthCertificateRequest::MIMES, 'max:'.HealthCertificateRequest::MAX_KB],
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('employees.fields.name'),
            'job_title' => __('employees.fields.job_title'),
            'category' => __('employees.fields.category'),
            'nationality' => __('employees.fields.nationality'),
            'phone' => __('employees.fields.phone'),
            'national_id' => __('employees.fields.national_id'),
            'hired_on' => __('employees.fields.hired_on'),
            'client_user_id' => __('employees.fields.user'),
            'certificate.number' => __('employees.fields.certificate_number'),
            'certificate.issuer' => __('employees.fields.issuer'),
            'certificate.issued_on' => __('employees.fields.issued_on'),
            'certificate.expires_on' => __('employees.fields.expires_on'),
            'certificate_file' => __('employees.fields.file'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function employeeData(): array
    {
        $data = [
            'name' => trim($this->string('name')->value()),
            'name_en' => $this->filled('name_en') ? trim($this->string('name_en')->value()) : null,
            'job_title' => $this->filled('job_title') ? trim($this->string('job_title')->value()) : null,
            'job_title_en' => $this->filled('job_title_en') ? trim($this->string('job_title_en')->value()) : null,
            'category' => $this->enum('category', EmployeeCategory::class),
            'handles_food' => $this->boolean('handles_food'),
            'nationality' => $this->filled('nationality') ? trim($this->string('nationality')->value()) : null,
            'phone' => $this->filled('phone') ? trim($this->string('phone')->value()) : null,
            'hired_on' => $this->filled('hired_on') ? $this->date('hired_on')?->toDateString() : null,
            'client_user_id' => $this->filled('client_user_id') ? $this->integer('client_user_id') : null,
            'notes' => $this->filled('notes') ? trim($this->string('notes')->value()) : null,
        ];

        // A blank ID field on edit keeps the stored number (it is never shown in full).
        if ($this->filled('national_id') || ! $this->route('employee') instanceof Employee) {
            $data['national_id'] = $this->filled('national_id') ? trim($this->string('national_id')->value()) : null;
        }

        return $data;
    }

    /**
     * @return array<string, string|null>|null
     */
    public function certificateData(): ?array
    {
        if (! $this->filled('certificate.number')) {
            return null;
        }

        return [
            'number' => trim((string) $this->input('certificate.number')),
            'issuer' => $this->filled('certificate.issuer') ? trim((string) $this->input('certificate.issuer')) : null,
            'issued_on' => $this->filled('certificate.issued_on') ? (string) $this->input('certificate.issued_on') : null,
            'expires_on' => (string) $this->input('certificate.expires_on'),
        ];
    }
}
