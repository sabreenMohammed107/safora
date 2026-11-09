<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\Hazard;
use App\Models\HazardAssociation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Where a hazard is expected: a sector, optionally one catalog product of that sector (private client
 * products are not library material) and one step type. The same hazard / sector / product / step
 * combination may exist only once.
 */
class HazardAssociationRequest extends FormRequest
{
    use ReadsTranslations;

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
        return [
            'sector_id' => ['required', 'integer', Rule::exists('sectors', 'id')],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('client_id')->where('sector_id', $this->integer('sector_id'))],
            'step_type_id' => ['nullable', 'integer', Rule::exists('process_step_types', 'id')],
            'default_severity' => ['nullable', 'integer', 'between:1,5'],
            'default_likelihood' => ['nullable', 'integer', 'between:1,5'],
            ...self::translatedRules('typical_controls', false, 1000),
            'reference' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Hazard $hazard */
            $hazard = $this->route('hazard');
            $current = $this->route('association');

            $duplicate = $hazard->associations()
                ->where('sector_id', $this->integer('sector_id'))
                ->where('product_id', $this->filled('product_id') ? $this->integer('product_id') : null)
                ->where('step_type_id', $this->filled('step_type_id') ? $this->integer('step_type_id') : null)
                ->when($current instanceof HazardAssociation, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('sector_id', __('hazards.validation.duplicate_association'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sector_id' => __('hazards.fields.sector'),
            'product_id' => __('hazards.fields.product'),
            'step_type_id' => __('hazards.fields.step_type'),
            'default_severity' => __('hazards.fields.severity'),
            'default_likelihood' => __('hazards.fields.likelihood'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function associationData(): array
    {
        return [
            'sector_id' => $this->integer('sector_id'),
            'product_id' => $this->filled('product_id') ? $this->integer('product_id') : null,
            'step_type_id' => $this->filled('step_type_id') ? $this->integer('step_type_id') : null,
            'default_severity' => $this->filled('default_severity') ? $this->integer('default_severity') : null,
            'default_likelihood' => $this->filled('default_likelihood') ? $this->integer('default_likelihood') : null,
            'typical_controls' => $this->localized('typical_controls'),
            'reference' => $this->filled('reference') ? trim($this->string('reference')->value()) : null,
        ];
    }
}
