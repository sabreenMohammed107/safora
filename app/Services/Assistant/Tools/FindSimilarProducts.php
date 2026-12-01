<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\StageHazard;
use App\Services\Haccp\Drafts\SimilarProducts;

/** The library products closest to a new product, to build its draft on. */
class FindSimilarProducts extends Tool
{
    public function __construct(private SimilarProducts $similar) {}

    public function name(): string
    {
        return 'find_similar_products';
    }

    public function description(): string
    {
        return 'Find the library products closest to a new product (shared words of the name, then same sector and '
            .'storage type). Returns up to 5 with code, name, sector, storage, number of stages and of CCP/OPRP '
            .'hazards, and a score. Use it before create_draft to pick a base product.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'The new product name, Arabic preferred, e.g. "سمبوسة مجمدة".'],
                'sector' => ['type' => 'string', 'description' => 'Sector key (SEC-01…) if known.'],
                'storage' => ['type' => 'string', 'description' => 'Storage type code (DRY, CHILLED, FROZEN…) if known.'],
            ],
            'required' => ['name'],
        ];
    }

    public function handle(array $input, Admin $admin): array
    {
        $name = $this->str($input, 'name');

        if ($name === null) {
            return ['error' => 'Give the product name.'];
        }

        $matches = $this->similar->find($name, $this->str($input, 'sector', 16), $this->str($input, 'storage', 32), 5);
        $ids = array_map(fn (array $match): int => $match['product']->id, $matches);
        $controls = StageHazard::query()
            ->join('product_stages', 'product_stages.id', '=', 'stage_hazards.stage_id')
            ->whereIn('product_stages.product_id', $ids)
            ->whereIn('stage_hazards.plan_class', [StageHazardClass::Ccp->value, StageHazardClass::Oprp->value])
            ->selectRaw('product_stages.product_id, count(*) as total')
            ->groupBy('product_stages.product_id')
            ->pluck('total', 'product_id');

        return [
            'count' => count($matches),
            'products' => array_map(fn (array $match): array => [
                'code' => $match['product']->code,
                'name' => $this->text($match['product']->getTranslations('name')),
                'sector' => $match['product']->sector?->key.' '.$match['product']->sector?->name,
                'storage' => $match['product']->storageType?->code,
                'stages' => $match['product']->stages_count,
                'ccp_oprp' => (int) ($controls[$match['product']->id] ?? 0),
                'score' => $match['score'],
            ], $matches),
            'note' => $matches === [] ? 'No close product: offer to start an empty draft, or ask for another name.' : null,
        ];
    }
}
