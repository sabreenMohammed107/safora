<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\StageHazardClass;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Writes the critical limit options of a hazard at a product stage. A hazard keeps one card (LC-…);
 * each new option is an alternative on it, and exactly one option of a card is the default.
 */
final class StageLimits
{
    /** The status of an empty card, worded as in the seed workbook. */
    public const string EMPTY_CARD_STATUS = 'لا يوجد رقم مرجعي — المصنع يحدده بدراسة';

    public const string EMPTY_CARD_STATUS_EN = 'No reference value — the factory sets it by a study';

    /**
     * Gives every CCP / OPRP hazard without a limit an empty card (option 0), as the seed workbook does,
     * so the limits screens list it until a limit is set. A bulk insert, like the re-classification that
     * calls it.
     *
     * @return int the number of cards added
     */
    public function addMissingCards(): int
    {
        return DB::transaction(function (): int {
            StageCriticalLimit::query()->lockForUpdate()->count();

            $hazards = StageHazard::query()
                ->join('product_stages', 'product_stages.id', '=', 'stage_hazards.stage_id')
                ->join('products', 'products.id', '=', 'product_stages.product_id')
                ->whereIn('stage_hazards.plan_class', [StageHazardClass::Ccp->value, StageHazardClass::Oprp->value])
                ->whereNotExists(fn (Builder $query) => $query->select(DB::raw(1))->from('stage_critical_limits')
                    ->whereColumn('stage_critical_limits.stage_hazard_id', 'stage_hazards.id'))
                ->orderBy('products.code')->orderBy('product_stages.sequence')->orderBy('stage_hazards.id')
                ->get(['stage_hazards.id', 'stage_hazards.plan_class', 'products.code as product_code']);

            $number = StageCriticalLimit::highestCardNumber();
            $now = now();
            $status = json_encode(['ar' => self::EMPTY_CARD_STATUS, 'en' => self::EMPTY_CARD_STATUS_EN], JSON_UNESCAPED_UNICODE);
            $rows = $hazards->map(function (StageHazard $hazard) use (&$number, $now, $status): array {
                $card = StageCriticalLimit::cardCode((string) $hazard->getAttribute('product_code'), ++$number);

                return [
                    'stage_hazard_id' => $hazard->id, 'code' => $card.'-0', 'card' => $card, 'option_no' => 0,
                    'control_class' => $hazard->plan_class->value, 'is_default' => false, 'status' => $status,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            });

            foreach ($rows->chunk(500) as $chunk) {
                StageCriticalLimit::query()->insert($chunk->values()->all());
            }

            return $rows->count();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function add(StageHazard $hazard, array $data): StageCriticalLimit
    {
        return DB::transaction(function () use ($hazard, $data): StageCriticalLimit {
            StageCriticalLimit::query()->lockForUpdate()->count();

            $product = $hazard->stage->product;
            $card = $hazard->criticalLimits()->value('card') ?? StageCriticalLimit::nextCard($product);

            // An empty option (a stage with no number yet) gives way to the first real limit.
            $existing = $hazard->criticalLimits()->get();
            $limit = new StageCriticalLimit($data);

            if ($existing->isNotEmpty() && ! (new LimitDisplay($limit))->isBlank()
                && $existing->every(fn (StageCriticalLimit $option): bool => (new LimitDisplay($option))->isBlank())) {
                StageCriticalLimit::query()->where('stage_hazard_id', $hazard->id)->delete();
            }

            $option = (int) StageCriticalLimit::query()->where('card', $card)->max('option_no') + 1;
            $limit = $hazard->criticalLimits()->create([...$data, 'card' => $card, 'option_no' => $option, 'code' => $card.'-'.$option]);
            $this->keepOneDefault($limit);

            return $limit;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(StageCriticalLimit $limit, array $data): void
    {
        DB::transaction(function () use ($limit, $data): void {
            $limit->update($data);
            $this->keepOneDefault($limit);
        });
    }

    public function delete(StageCriticalLimit $limit): void
    {
        DB::transaction(function () use ($limit): void {
            $limit->delete();

            if ($limit->is_default) {
                StageCriticalLimit::query()->where('card', $limit->card)->orderBy('option_no')->first()?->update(['is_default' => true]);
            }
        });
    }

    /**
     * The option marked default unmarks the others; a card with no default makes this option the default.
     */
    private function keepOneDefault(StageCriticalLimit $limit): void
    {
        $others = StageCriticalLimit::query()->where('card', $limit->card)->whereKeyNot($limit->id);

        if ($limit->is_default) {
            $others->update(['is_default' => false]);
        } elseif (! (clone $others)->where('is_default', true)->exists()) {
            $limit->update(['is_default' => true]);
        }
    }
}
