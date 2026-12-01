<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;

/** A library product's HACCP plan: stages, hazards, S×L, class and limits with their codes. */
class GetProductPlan extends Tool
{
    public function name(): string
    {
        return 'get_product_plan';
    }

    public function description(): string
    {
        return 'The HACCP plan of a library product by code (PRD-0032): its stages in order (stage codes), the general '
            .'hazards at each stage (LH codes), S×L, class (CCP/OPRP/PRP), control measure, and every critical limit '
            .'option with its limit code and summary (e.g. "≥ 72 °C · ≥ 15 s"). Limit codes are what copy_limit takes.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'code' => ['type' => 'string', 'description' => 'Product code, e.g. PRD-0032.'],
            ],
            'required' => ['code'],
        ];
    }

    public function handle(array $input, Admin $admin): array
    {
        $product = Product::query()->whereNull('client_id')->where('code', strtoupper((string) $this->str($input, 'code', 16)))
            ->with(['sector', 'storageType', 'stages.hazards' => fn ($query) => $query->with(['generalHazard', 'criticalLimits'])->orderBy('id')])
            ->first();

        if ($product === null) {
            return ['error' => 'No library product with this code.'];
        }

        return [
            'code' => $product->code,
            'name' => $this->text($product->getTranslations('name')),
            'sector' => $product->sector?->key,
            'storage' => $product->storageType?->code,
            'stages' => $product->stages->map(fn (ProductStage $stage): array => [
                'code' => $stage->code,
                'name' => $this->text($stage->getTranslations('name')),
                'conditional' => (bool) $stage->is_conditional,
                'hazards' => $stage->hazards->map(fn (StageHazard $hazard): array => array_filter([
                    'hazard' => $hazard->generalHazard->code.' '.$this->text($hazard->generalHazard->getTranslations('name')),
                    'S×L' => $hazard->severity !== null ? $hazard->severity.'×'.$hazard->likelihood : null,
                    'class' => $hazard->plan_class?->value,
                    'control_measure' => $this->text($hazard->getTranslations('control_measure')) ?: null,
                    'limits' => $hazard->criticalLimits
                        ->map(fn (StageCriticalLimit $limit): string => $limit->code.($limit->is_default ? ' (default)' : '').': '.($limit->summary() ?: 'empty card'))
                        ->all(),
                ], fn (mixed $value): bool => $value !== null && $value !== []))->all(),
            ])->all(),
        ];
    }
}
