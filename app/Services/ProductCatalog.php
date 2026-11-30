<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Normalizer;

/**
 * Searches SAFORA's whole product catalogue for a client, across every active sector, including the
 * sectors the client has not added yet (the add-sector dialog and the check before a product request).
 * Only catalogue products and the client's own private products are searched: another client's private
 * products never appear. Names are matched in PHP with the same Arabic folding as the portal's live
 * search (hamza forms, ة/ه, ى/ي, harakat, a leading «ال»).
 */
class ProductCatalog
{
    public const MAX_RESULTS = 60;

    public const IN_BRANCH = 'in_branch';

    public const ALLOWED = 'allowed';

    public const ADDABLE = 'addable';

    /**
     * Matching products, best first.
     *
     * @return list<array{code: string, name: string, name_ar: string, name_en: ?string, sector: array{key: string, name: string}, status: string}>
     */
    public function search(Client $client, ?ClientBranch $branch, string $query, int $limit = 8): array
    {
        $tokens = $this->tokens($query);

        if ($tokens === []) {
            return [];
        }

        $phrase = implode(' ', $tokens);
        $allowedIds = $client->allowedSectors()->pluck('id')->flip();
        $inBranch = $branch === null ? collect() : DB::table('branch_products')->where('branch_id', $branch->id)->pluck('product_id')->flip();

        $matches = [];

        $candidates = Product::query()
            ->active()
            ->visibleTo($client)
            ->whereHas('sector', fn (Builder $sector) => $sector->where('active', true))
            ->with('sector:id,key,name')
            ->get(['id', 'code', 'name', 'sector_id', 'client_id']);

        foreach ($candidates as $product) {
            $text = $this->normalize(implode(' ', [$product->code, ...array_values($product->getTranslations('name'))]));
            $hits = count(array_filter($tokens, fn (string $token): bool => $this->contains($text, $token)));

            if ($hits === 0 || $hits < (int) ceil(count($tokens) / 2)) {
                continue;
            }

            $matches[] = [
                'product' => $product,
                'rank' => [str_contains($text, $phrase) ? 0 : 1, -$hits, mb_strlen($product->name)],
            ];
        }

        usort($matches, fn (array $a, array $b): int => $a['rank'] <=> $b['rank']);

        return array_map(fn (array $match): array => [
            'code' => $match['product']->code,
            'name' => $match['product']->name,
            'name_ar' => (string) ($match['product']->getTranslation('name', 'ar', false) ?: $match['product']->name),
            'name_en' => $match['product']->getTranslation('name', 'en', false) ?: null,
            'sector' => ['key' => $match['product']->sector->key, 'name' => $match['product']->sector->name],
            'status' => match (true) {
                $inBranch->has($match['product']->id) => self::IN_BRANCH,
                $allowedIds->has($match['product']->sector_id) => self::ALLOWED,
                default => self::ADDABLE,
            },
        ], array_slice($matches, 0, max(1, min($limit, self::MAX_RESULTS))));
    }

    /**
     * Folds text the way the portal's JavaScript normalizeSearch() does.
     */
    public function normalize(string $value): string
    {
        $value = mb_strtolower($value);

        if (class_exists(Normalizer::class)) {
            $value = (string) Normalizer::normalize($value, Normalizer::FORM_KD);
        }

        $value = (string) preg_replace('/[\p{Mn}ـ]/u', '', $value);
        $value = strtr($value, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه']);
        $value = strtr($value, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)));

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * @return list<string>
     */
    private function tokens(string $query): array
    {
        $words = explode(' ', $this->normalize(mb_substr($query, 0, 100)));

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) >= 2)));
    }

    /**
     * A token also matches by its light Arabic stem: without a leading «ال», a final «ة» (folded to «ه»)
     * or a plural «ات», so "الجبنة" finds "جبن أبيض" and "عصائر"/"عصيرات" style variants come closer.
     */
    private function contains(string $text, string $token): bool
    {
        foreach ($this->stems($token) as $stem) {
            if (str_contains($text, $stem)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function stems(string $token): array
    {
        $stems = [$token];

        if (mb_strlen($token) > 4 && str_starts_with($token, 'ال')) {
            $stems[] = $token = mb_substr($token, 2);
        }

        if (mb_strlen($token) > 4 && str_ends_with($token, 'ات')) {
            $stems[] = mb_substr($token, 0, -2);
        } elseif (mb_strlen($token) > 3 && str_ends_with($token, 'ه')) {
            $stems[] = mb_substr($token, 0, -1);
        }

        return $stems;
    }
}
