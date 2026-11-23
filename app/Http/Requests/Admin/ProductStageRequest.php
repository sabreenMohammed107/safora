<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A stage of a product's process. A new stage is inserted after the chosen stage, or first when none is chosen.
 */
class ProductStageRequest extends FormRequest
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
        /** @var Product $product */
        $product = $this->route('product');

        return [
            ...self::translatedRules('name', max: 200),
            'is_conditional' => ['boolean'],
            'position' => ['nullable', 'string', 'in:start,end'],
            'after_stage_id' => ['nullable', 'integer', Rule::exists('product_stages', 'id')->where('product_id', $product->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name.ar' => __('reference.fields.stage_name')];
    }

    /**
     * @return array{name: array<string, string>, is_conditional: bool}
     */
    public function stageData(): array
    {
        return ['name' => $this->localized('name'), 'is_conditional' => $this->boolean('is_conditional')];
    }
}
