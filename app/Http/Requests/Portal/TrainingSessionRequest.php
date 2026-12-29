<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A group training session in the open branch: one course, date, provider and attendance file, and the
 * attendees with a result each (`attendees[employee id] = result`). Employees outside the branch are
 * ignored by the service.
 */
class TrainingSessionRequest extends FormRequest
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
        return [
            'training_course_id' => ['required', 'integer', EmployeeTrainingRequest::courseRule($this->user())],
            'trained_on' => ['required', 'date', 'before_or_equal:today'],
            'provider' => ['nullable', 'string', 'max:150'],
            'trainer' => ['nullable', 'string', 'max:120'],
            'expires_on' => ['nullable', 'date', 'after:trained_on'],
            'attendees' => ['required', 'array', 'min:1', 'max:500'],
            'attendees.*' => ['required', Rule::in(EmployeeTraining::RESULTS)],
            'file' => ['nullable', 'file', 'mimes:'.HealthCertificateRequest::MIMES, 'max:'.HealthCertificateRequest::MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'training_course_id' => __('employees.fields.course'),
            'trained_on' => __('employees.fields.trained_on'),
            'provider' => __('employees.fields.provider'),
            'trainer' => __('employees.fields.trainer'),
            'expires_on' => __('employees.fields.expires_on'),
            'attendees' => __('employees.session.attendees'),
            'file' => __('employees.session.attendance_file'),
        ];
    }

    public function course(): TrainingCourse
    {
        return TrainingCourse::query()->findOrFail($this->integer('training_course_id'));
    }

    /**
     * @return array<int, string> employee id => result
     */
    public function attendees(): array
    {
        $attendees = [];

        foreach ((array) $this->input('attendees', []) as $id => $result) {
            if (ctype_digit((string) $id)) {
                $attendees[(int) $id] = (string) $result;
            }
        }

        return $attendees;
    }

    /**
     * @return array<string, string|null>
     */
    public function sessionData(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;

        return [
            'trained_on' => $this->string('trained_on')->value(),
            'provider' => $text('provider'),
            'trainer' => $text('trainer'),
            'expires_on' => $text('expires_on'),
        ];
    }
}
