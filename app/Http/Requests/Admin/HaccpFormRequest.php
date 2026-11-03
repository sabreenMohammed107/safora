<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\FormLayout;
use App\Enums\ProgramStatus;
use App\Models\HaccpForm;
use App\Services\Forms\FormConfigNormalizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * A form saved from the studio. The structure arrives as JSON in `config` and is validated and
 * whitelisted per layout by FormConfigNormalizer. The program and layout are chosen on create
 * only — the code derives from the program and the layout shapes existing records.
 */
class HaccpFormRequest extends FormRequest
{
    /** @var array<string, mixed>|null */
    private ?array $normalizedConfig = null;

    /**
     * Determine if the user is authorized to make this request (route middleware: can:haccp.manage).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $creating = $this->form() === null;

        return [
            'program_id' => [Rule::requiredIf($creating), Rule::exists('haccp_programs', 'id')],
            'layout_type' => [Rule::requiredIf($creating), Rule::enum(FormLayout::class)],
            'title.ar' => ['required', 'string', 'max:200'],
            'title.en' => ['nullable', 'string', 'max:200'],
            'frequency.ar' => ['nullable', 'string', 'max:120'],
            'frequency.en' => ['nullable', 'string', 'max:120'],
            'status' => ['required', Rule::enum(ProgramStatus::class)],
            'config' => ['required', 'json', 'max:200000'],
            'map_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_map' => ['boolean'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['config', 'layout_type'])) {
                return;
            }

            try {
                $this->normalizedConfig = app(FormConfigNormalizer::class)
                    ->normalize($this->layout(), json_decode($this->string('config')->value(), true));
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $messages) {
                    $validator->errors()->add('config', __('forms.validation.config', ['message' => $messages[0]]));
                }
            }
        }];
    }

    public function layout(): FormLayout
    {
        return $this->form()?->layout_type ?? $this->enum('layout_type', FormLayout::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function formData(): array
    {
        $localized = fn (string $field): array => array_filter([
            'ar' => trim((string) $this->input($field.'.ar')),
            'en' => trim((string) $this->input($field.'.en')),
        ], fn (string $text): bool => $text !== '');

        return [
            'title' => $localized('title'),
            'frequency' => $localized('frequency'),
            'status' => $this->enum('status', ProgramStatus::class),
            'config' => $this->normalizedConfig,
        ];
    }

    public function wantsMapUpload(): bool
    {
        return $this->layout() === FormLayout::SiteMap && $this->hasFile('map_image');
    }

    public function wantsMapRemoved(): bool
    {
        return $this->layout() === FormLayout::SiteMap && $this->boolean('remove_map');
    }

    private function form(): ?HaccpForm
    {
        return $this->route('form');
    }
}
