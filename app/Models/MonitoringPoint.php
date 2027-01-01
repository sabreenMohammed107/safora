<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MonitoringFrequency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A branch's own settings for one control point of its plans (product × stage × general hazard): on or
 * off, how often it is measured, by whom, where it sits on the round. No row = the defaults (on, the
 * library limit's frequency, the branch's quality officer).
 */
#[Fillable(['client_id', 'branch_id', 'product_id', 'stage_code', 'hazard_code', 'active', 'frequency', 'hours', 'weekday', 'officer_id', 'location', 'sort'])]
class MonitoringPoint extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'frequency' => MonitoringFrequency::class,
            'hours' => 'integer',
            'weekday' => 'integer',
            'officer_id' => 'integer',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function officer(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'officer_id');
    }

    public static function keyOf(int $productId, string $stage, string $hazard): string
    {
        return $productId.'|'.$stage.'|'.$hazard;
    }

    public function key(): string
    {
        return self::keyOf($this->product_id, $this->stage_code, $this->hazard_code);
    }
}
