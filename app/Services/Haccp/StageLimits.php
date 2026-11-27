<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use Illuminate\Support\Facades\DB;

/**
 * Writes the critical limit options of a hazard at a product stage. A hazard keeps one card (LC-…);
 * each new option is an alternative on it, and exactly one option of a card is the default.
 */
final class StageLimits
{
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
