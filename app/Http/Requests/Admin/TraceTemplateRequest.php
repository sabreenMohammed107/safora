<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ProgramStatus;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\HaccpTraceTemplate;
use App\Services\Haccp\LibrarySchema;
use App\Services\Haccp\TableNormalizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * A traceability product and the sample rows of its eleven tabs (`records[tr01]` … as JSON), each
 * validated / whitelisted against the tab's fields. The code is chosen on create only.
 */
class TraceTemplateRequest extends FormRequest
{
    use ReadsTranslations;

    /** @var array<string, list<array<string, mixed>>> */
    private array $records = [];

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
        $rules = [
            ...self::translatedRules('name', max: 160),
            ...self::translatedRules('category', false, 120),
            ...self::translatedRules('notes', false, 1000),
            'sector' => ['required', 'string', Rule::exists('sectors', 'key')],
            'status' => ['required', Rule::enum(ProgramStatus::class)],
            'records' => ['required', 'array'],
        ];

        foreach (array_keys(LibrarySchema::traceTabs()) as $tab) {
            $rules['records.'.$tab] = ['required', 'json', 'max:200000'];
        }

        if ($this->template() === null) {
            $rules['code'] = ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9-]{2,23}$/', Rule::unique('haccp_trace_templates', 'code')];
        }

        return $rules;
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (LibrarySchema::traceTabs() as $tab => $definition) {
                if ($validator->errors()->has('records.'.$tab)) {
                    continue;
                }

                try {
                    $this->records[$tab] = app(TableNormalizer::class)->normalize($definition['fields'], json_decode($this->string('records.'.$tab)->value(), true), $tab);
                } catch (ValidationException $exception) {
                    $validator->errors()->add('records.'.$tab, __('library.trace.tabs.'.$tab).': '.collect($exception->errors())->flatten()->first());
                }
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        return [
            'name' => $this->localized('name'),
            'sector' => $this->string('sector')->value(),
            'category' => $this->localized('category'),
            'notes' => $this->localized('notes'),
            'status' => $this->enum('status', ProgramStatus::class),
            'sample_records' => $this->records,
        ];
    }

    private function template(): ?HaccpTraceTemplate
    {
        return $this->route('trace');
    }
}
