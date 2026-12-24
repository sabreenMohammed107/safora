<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A violation report: violator number, date and time, place, description, photos / videos and the
 * action taken on the spot.
 */
class ViolationRequest extends FormRequest
{
    public const int MAX_FILES = 6;

    /** Kilobytes per photo or video. */
    public const int MAX_FILE_KB = 51200;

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
            'violator_number' => ['required', 'string', 'max:64'],
            'occurred_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toDateTimeString()],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'immediate_action' => ['nullable', 'string', 'max:5000'],
            'media' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'media.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,heic,mp4,mov,webm,3gp', 'max:'.self::MAX_FILE_KB],
        ];
    }

    /**
     * @return array{violator_number: string, occurred_at: string, location: string, description: string, immediate_action: string|null}
     */
    public function violationData(): array
    {
        return [
            'violator_number' => trim((string) $this->validated('violator_number')),
            'occurred_at' => (string) $this->validated('occurred_at'),
            'location' => trim((string) $this->validated('location')),
            'description' => trim((string) $this->validated('description')),
            'immediate_action' => filled($this->validated('immediate_action')) ? trim((string) $this->validated('immediate_action')) : null,
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    public function mediaFiles(): array
    {
        return array_values(array_filter((array) $this->file('media', []), fn ($file): bool => $file instanceof UploadedFile));
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'violator_number' => __('violations.fields.violator_number'),
            'occurred_at' => __('violations.fields.occurred_at'),
            'location' => __('violations.fields.location'),
            'description' => __('violations.fields.description'),
            'immediate_action' => __('violations.fields.immediate_action'),
            'media' => __('violations.fields.media'),
            'media.*' => __('violations.fields.media'),
        ];
    }
}
