<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\TrainingAudience;
use App\Http\Requests\Concerns\ReadsTranslations;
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
            'validity_months' => ['nullable', 'integer', 'between:1,120'],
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
            'validity_months' => __('employees.fields.validity_months'),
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
            'validity_months' => $this->filled('validity_months') ? $this->integer('validity_months') : null,
            'audience' => $this->enum('audience', TrainingAudience::class),
            'sort_order' => $this->integer('sort_order'),
            'active' => $this->boolean('active', true),
        ];
    }
}
