<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Models\ClientUser;
use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * A training an employee attended. The course is SAFORA's or the company's own (active); a blank expiry
 * is filled from the course validity.
 */
class EmployeeTrainingRequest extends FormRequest
{
    /** Its own error bag: the profile page also holds the certificate dialog. */
    protected $errorBag = 'training';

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
            'training_course_id' => ['required', 'integer', self::courseRule($this->user())],
            'trained_on' => ['required', 'date', 'before_or_equal:today'],
            'provider' => ['nullable', 'string', 'max:150'],
            'trainer' => ['nullable', 'string', 'max:120'],
            'certificate_number' => ['nullable', 'string', 'max:64'],
            'result' => ['required', Rule::in(EmployeeTraining::RESULTS)],
            'score' => ['nullable', 'string', 'max:32'],
            'expires_on' => ['nullable', 'date', 'after:trained_on'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'mimes:'.HealthCertificateRequest::MIMES, 'max:'.HealthCertificateRequest::MAX_KB],
        ];
    }

    public static function courseRule(mixed $user): Exists
    {
        $clientId = $user instanceof ClientUser ? $user->client_id : 0;

        return Rule::exists('training_courses', 'id')->where('active', true)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $clientId));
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
            'certificate_number' => __('employees.fields.training_certificate'),
            'result' => __('employees.fields.result'),
            'score' => __('employees.fields.score'),
            'expires_on' => __('employees.fields.expires_on'),
            'notes' => __('employees.fields.notes'),
            'file' => __('employees.fields.file'),
        ];
    }

    public function course(): TrainingCourse
    {
        return TrainingCourse::query()->findOrFail($this->integer('training_course_id'));
    }

    /**
     * @return array<string, string|null>
     */
    public function trainingData(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;

        return [
            'trained_on' => $this->string('trained_on')->value(),
            'provider' => $text('provider'),
            'trainer' => $text('trainer'),
            'certificate_number' => $text('certificate_number'),
            'result' => $this->string('result')->value(),
            'score' => $text('score'),
            'expires_on' => $text('expires_on'),
            'notes' => $text('notes'),
        ];
    }
}
