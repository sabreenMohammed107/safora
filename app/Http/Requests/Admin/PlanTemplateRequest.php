<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ProgramStatus;
use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\HaccpPlanTemplate;
use App\Services\Haccp\LibrarySchema;
use App\Services\Haccp\TableNormalizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * A HACCP plan template: document data plus its per-product sections, each posted as JSON and
 * validated / whitelisted by TableNormalizer against LibrarySchema::planTables(). The key is chosen on
 * create only (branches will link by it).
 */
class PlanTemplateRequest extends FormRequest
{
    use ReadsTranslations;

    /** @var array<string, list<array<string, mixed>>> */
    private array $tables = [];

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
            'key' => [Rule::requiredIf($this->template() === null), 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,31}$/', Rule::unique('haccp_plan_templates', 'key')],
            ...self::translatedRules('name', max: 120),
            'icon' => ['required', 'string', 'max:64', 'regex:/^fa-[a-z0-9-]+$/'],
            'doc_no' => ['required', 'string', 'max:32'],
            'version' => ['required', 'string', 'max:8'],
            'issue_date' => ['nullable', 'date'],
            'sectors' => ['required', 'array', 'min:1', 'max:10'],
            'sectors.*' => ['string', 'distinct', Rule::exists('sectors', 'key')],
            ...self::translatedRules('review_cycle', false, 500),
            ...self::translatedRules('scope', false, 500),
            ...self::translatedRules('doc_status', false, 500),
            'status' => ['required', Rule::enum(ProgramStatus::class)],
        ];

        foreach (array_keys(LibrarySchema::planTables()) as $table) {
            $rules[$table] = ['required', 'json', 'max:500000'];
        }

        return $this->template() === null ? $rules : collect($rules)->except('key')->all();
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (LibrarySchema::planTables() as $table => $columns) {
                if ($validator->errors()->has($table)) {
                    continue;
                }

                try {
                    $this->tables[$table] = app(TableNormalizer::class)->normalize($columns, json_decode($this->string($table)->value(), true), $table);
                } catch (ValidationException $exception) {
                    $validator->errors()->add($table, __('library.plans.sections.'.($table === 'ccps' ? 'ccp' : ($table === 'oprps' ? 'oprp' : $table))).': '.collect($exception->errors())->flatten()->first());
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
            ...$this->safe()->only(['icon', 'doc_no', 'version', 'issue_date']),
            'sectors' => array_values($this->validated('sectors')),
            'name' => $this->localized('name'),
            'review_cycle' => $this->localized('review_cycle'),
            'scope' => $this->localized('scope'),
            'doc_status' => $this->localized('doc_status'),
            'status' => $this->enum('status', ProgramStatus::class),
            ...$this->tables,
        ];
    }

    private function template(): ?HaccpPlanTemplate
    {
        return $this->route('template');
    }
}
