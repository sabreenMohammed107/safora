<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ReadsTranslations;
use App\Models\SectorCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A client category (CAT-…): its name, icon, the SAFORA sectors it grants and whether registration offers it.
 */
class SectorCategoryRequest extends FormRequest
{
    use ReadsTranslations;

    /** Icons offered in the category dialog (11_ClientCenter.html ICONS). */
    public const array ICONS = [
        'fa-hospital', 'fa-utensils', 'fa-hotel', 'fa-industry', 'fa-truck-ramp-box', 'fa-bread-slice',
        'fa-store', 'fa-school', 'fa-plane', 'fa-mug-hot', 'fa-building', 'fa-cow',
    ];

    /**
     * Determine if the user is authorized to make this request (route middleware: can:categories.manage).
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
            ...self::translatedRules('name', max: 120),
            'icon' => ['required', Rule::in(self::ICONS)],
            'active' => ['boolean'],
            'sectors' => ['array'],
            'sectors.*' => ['integer', Rule::exists('sectors', 'id')],
        ];
    }

    /**
     * Two categories may not share an Arabic name.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $name = trim((string) $this->input('name.ar'));
                $current = $this->route('category');

                $taken = $name !== '' && SectorCategory::query()
                    ->when($current instanceof SectorCategory, fn ($query) => $query->whereKeyNot($current->getKey()))
                    ->where('name->ar', $name)
                    ->exists();

                if ($taken) {
                    $validator->errors()->add('name.ar', __('admin.categories.name_taken'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name.ar' => __('admin.categories.fields.name_ar'), 'name.en' => __('admin.categories.fields.name_en')];
    }

    /**
     * @return array{name: array<string, string>, icon: string, active: bool}
     */
    public function categoryData(): array
    {
        return ['name' => $this->localized('name'), 'icon' => $this->string('icon')->value(), 'active' => $this->boolean('active')];
    }

    /**
     * @return list<int>
     */
    public function sectorIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->input('sectors', []))));
    }
}
