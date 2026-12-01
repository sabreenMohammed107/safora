<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

/**
 * The library products closest to a new product: shared words of the name (Arabic and English, folded and lightly
 * stemmed), then the same sector, then the same storage type. Only catalogue products (no client's private product)
 * that have stages.
 */
final class SimilarProducts
{
    private const float SECTOR_BONUS = 0.25;

    private const float STORAGE_BONUS = 0.1;

    private const float MIN_SCORE = 0.2;

    /** @var Collection<int, Product>|null */
    private ?Collection $catalogue = null;

    /**
     * @return list<array{product: Product, score: float, name_score: float}> best first
     */
    public function find(string $name, ?string $sectorKey = null, ?string $storageCode = null, int $limit = 5): array
    {
        $matches = [];

        foreach ($this->catalogue() as $product) {
            $nameScore = max(array_map(fn (string $text): float => TextMatch::similarity($name, $text), array_values($product->getTranslations('name')) ?: ['']));
            $score = $nameScore
                + ($sectorKey !== null && $product->sector?->key === $sectorKey ? self::SECTOR_BONUS : 0)
                + ($storageCode !== null && $product->storageType?->code === $storageCode ? self::STORAGE_BONUS : 0);

            if ($nameScore > 0 && $score >= self::MIN_SCORE) {
                $matches[] = ['product' => $product, 'score' => round($score, 3), 'name_score' => round($nameScore, 3)];
            }
        }

        usort($matches, fn (array $a, array $b): int => [$b['score'], $a['product']->code] <=> [$a['score'], $b['product']->code]);

        return array_slice($matches, 0, max(1, $limit));
    }

    /**
     * @return Collection<int, Product>
     */
    private function catalogue(): Collection
    {
        return $this->catalogue ??= Product::query()
            ->whereNull('client_id')
            ->where('active', true)
            ->whereHas('stages')
            ->with(['sector:id,key,name', 'storageType:id,code,name'])
            ->withCount('stages')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'sector_id', 'storage_type_id']);
    }
}
