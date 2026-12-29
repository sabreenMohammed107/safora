<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TrainingAudience;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\TrainingCourse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A training course: SAFORA's library (admin, can:haccp.manage) or a company's own (portal owners).
 * Codes are given by the server (TRN-xx in the admin, CT-xx in the portal).
 */
class TrainingCourseRequest extends FormRequest
{
    use ReadsTranslations;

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
            ...self::translatedRules('name', max: 150),
            ...self::translatedRules('description', required: false, max: 1000),
            ...self::translatedRules('topics', required: false, max: 2000),
            'validity_months' => ['nullable', 'integer', 'between:1,120'],
            'hours' => ['nullable', 'integer', 'between:1,500'],
            'icon' => ['nullable', Rule::in(TrainingCourse::ICONS)],
            'color' => ['nullable', Rule::in(array_keys(TrainingCourse::COVERS))],
            'audience' => ['required', Rule::enum(TrainingAudience::class)],
            'sort_order' => ['nullable', 'integer', 'between:0,999'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name.ar' => __('employees.fields.course_name'),
            'name.en' => __('employees.fields.course_name'),
            'description.ar' => __('employees.fields.course_description'),
            'description.en' => __('employees.fields.course_description'),
            'topics.ar' => __('employees.fields.course_topics'),
            'topics.en' => __('employees.fields.course_topics'),
            'validity_months' => __('employees.fields.validity_months'),
            'hours' => __('employees.fields.course_hours'),
            'audience' => __('employees.fields.audience'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function courseData(): array
    {
        return [
            'name' => $this->localized('name'),
            'description' => $this->localized('description'),
            'topics' => $this->localized('topics'),
            'validity_months' => $this->filled('validity_months') ? $this->integer('validity_months') : null,
            'hours' => $this->filled('hours') ? $this->integer('hours') : null,
            'icon' => $this->input('icon') ?: null,
            'color' => $this->input('color') ?: null,
            'audience' => $this->enum('audience', TrainingAudience::class),
            'sort_order' => $this->integer('sort_order'),
            'active' => $this->boolean('active', true),
        ];
    }
}
