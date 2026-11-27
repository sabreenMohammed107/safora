<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\GeneralHazard;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Read-only lists drawn from the plans of the products in view (docs/html-assets/11_ClientCenter.html):
 * the CCP / OPRP control points, every critical limit, and one card per general hazard. Each takes the
 * products and their plans as given by ProductPlans::plansFor().
 */
class BranchPlanRows
{
    public function __construct(private readonly ProductPlans $plans) {}

    /**
     * Every CCP and OPRP hazard of the plans, in flow order, numbered CCP-1… / OPRP-1… per product.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int, PlanSlice>  $plans
     * @return list<array<string, mixed>>
     */
    public function controlPoints(Collection $products, array $plans): array
    {
        $rows = [];

        foreach ($products as $product) {
            $plan = $plans[$product->id];
            $number = ['CCP' => 0, 'OPRP' => 0];

            foreach ($plan->stages() as $stage) {
                foreach ($plan->hazards($stage['code']) as $hazard) {
                    if (! in_array($hazard['cls'], ['CCP', 'OPRP'], true)) {
                        continue;
                    }

                    $rows[] = [
                        'number' => $hazard['cls'].'-'.++$number[$hazard['cls']],
                        'cls' => $hazard['cls'],
                        'product' => $product,
                        'stage' => $stage,
                        'hazard' => $hazard,
                        'hazardName' => $this->hazardName($hazard['hazard']),
                        'limit' => $plan->defaultLimit($stage['code'], $hazard['hazard']),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * Every critical limit of the plans, by product, stage order, card and option.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int, PlanSlice>  $plans
     * @return list<array<string, mixed>>
     */
    public function limits(Collection $products, array $plans): array
    {
        $rows = [];

        foreach ($products as $product) {
            $plan = $plans[$product->id];
            $stages = collect($plan->stages())->keyBy('code');
            $cards = collect($plan->allLimits())->groupBy('card');

            foreach ($plan->allLimits() as $limit) {
                $stage = $stages->get($limit['stage']);
                $hazard = $plan->hazard($limit['stage'], $limit['hazard']);
                $alternatives = $cards->get($limit['card'], collect())->sortBy('opt')->values();

                $rows[] = [
                    'product' => $product,
                    'stage' => $stage,
                    'hazard' => $hazard,
                    'hazardCode' => $limit['hazard'],
                    'hazardName' => $this->hazardName($limit['hazard']),
                    'group' => $this->plans->generalHazards()->get($limit['hazard'])?->group,
                    'cls' => $hazard['cls'] ?? $limit['cls'],
                    'limit' => $limit,
                    'option' => $alternatives->search(fn (array $item): bool => $item['code'] === $limit['code']) + 1,
                    'options' => $alternatives->count(),
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => strcmp($a['product']->code, $b['product']->code)
            ?: $a['stage']['seq'] <=> $b['stage']['seq']
            ?: strcmp($a['limit']['card'], $b['limit']['card'])
            ?: $a['limit']['opt'] <=> $b['limit']['opt']);

        return $rows;
    }

    /**
     * One card per general hazard found in the plans: in how many products and stages, the S and L
     * ranges, the highest S×L, the class split, and the stages with the highest score first.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int, PlanSlice>  $plans
     * @return list<array<string, mixed>>
     */
    public function hazardCards(Collection $products, array $plans): array
    {
        $cards = [];

        foreach ($products as $product) {
            $plan = $plans[$product->id];

            foreach ($plan->stages() as $stage) {
                foreach ($plan->hazards($stage['code']) as $hazard) {
                    $code = $hazard['hazard'];
                    $score = $hazard['s'] !== null && $hazard['l'] !== null ? $hazard['s'] * $hazard['l'] : null;
                    $card = $cards[$code] ?? ['stages' => 0, 'products' => [], 's' => [], 'l' => [], 'top' => null, 'classes' => ['CCP' => 0, 'OPRP' => 0, 'PRP' => 0], 'rows' => []];

                    $card['stages']++;
                    $card['products'][$product->code] ??= ['product' => $product, 'count' => 0, 'top' => null, 'stages' => []];
                    $card['products'][$product->code]['count']++;
                    $card['products'][$product->code]['stages'][] = PlanSlice::text($stage['name']);
                    $card['products'][$product->code]['top'] = max($card['products'][$product->code]['top'] ?? $score, $score);

                    if ($hazard['s'] !== null) {
                        $card['s'][] = $hazard['s'];
                    }

                    if ($hazard['l'] !== null) {
                        $card['l'][] = $hazard['l'];
                    }

                    $card['top'] = $score === null ? $card['top'] : max($card['top'] ?? $score, $score);

                    if (isset($card['classes'][$hazard['cls'] ?? ''])) {
                        $card['classes'][$hazard['cls']]++;
                    }

                    $card['rows'][] = ['product' => $product, 'stage' => $stage, 'score' => $score, 'cls' => $hazard['cls'], 's' => $hazard['s'], 'l' => $hazard['l']];
                    $cards[$code] = $card;
                }
            }
        }

        ksort($cards);

        return collect($cards)->map(function (array $card, string $code): array {
            usort($card['rows'], fn (array $a, array $b): int => ($b['score'] ?? -1) <=> ($a['score'] ?? -1) ?: strcmp($a['stage']['code'], $b['stage']['code']));
            $products = collect($card['products'])->sortBy([fn (array $a, array $b): int => ($b['top'] ?? -1) <=> ($a['top'] ?? -1), fn (array $a, array $b): int => strcmp($a['product']->code, $b['product']->code)])->values();

            return [
                'code' => $code,
                'hazard' => $this->plans->generalHazards()->get($code),
                'stages' => $card['stages'],
                'products' => $products->all(),
                'severity' => self::range($card['s']),
                'likelihood' => self::range($card['l']),
                'top' => $card['top'],
                'classes' => $card['classes'],
                'rows' => $card['rows'],
            ];
        })->values()->all();
    }

    public function hazardName(string $code): string
    {
        $hazard = $this->plans->generalHazards()->get($code);

        return $hazard instanceof GeneralHazard ? $hazard->name : $code;
    }

    /**
     * "2–4", "3", or "—".
     *
     * @param  list<int>  $values
     */
    private static function range(array $values): string
    {
        if ($values === []) {
            return '—';
        }

        return min($values) === max($values) ? (string) min($values) : min($values).'–'.max($values);
    }
}
