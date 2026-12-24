<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Http\Requests\Admin\ProductPlanDocumentRequest;
use App\Services\Haccp\BranchPlanDocuments;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A branch's HACCP plan document saved from «بيانات الخطة»: the admin document's own fields (document control,
 * description items, raw materials) plus the site tables (team, PRP matrix, verification). The stages, hazards
 * and limits sent with the page are ignored: the branch edits them on its plan page.
 */
class PlanDocumentRequest extends ProductPlanDocumentRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = array_filter(
            parent::rules(),
            fn (string $field): bool => ! preg_match('/^(flow|hazards|limits)(\.|$)/', $field),
            ARRAY_FILTER_USE_KEY,
        );

        $rules['refs'] = ['nullable', 'array'];

        foreach (BranchPlanDocuments::SITE_TABLES as $table => $columns) {
            $rules["refs.{$table}"] = ['nullable', 'array', 'max:100'];
            $rules["refs.{$table}.*"] = ['array'];

            foreach ($columns as $column) {
                $rules["refs.{$table}.*.{$column}"] = ['nullable', 'string', 'max:2000'];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    public function plan(): array
    {
        $plan = parent::plan();
        $plan['refs'] = $this->validated('refs') ?? [];

        return $plan;
    }
}
