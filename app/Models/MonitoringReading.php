<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProductDisposition;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One measurement of a control point (MR-00001 per company), with the limit it was judged against kept
 * as it stood then (`limit`). A deviation carries the quality officer's immediate action and what
 * happened to the product; a held product is released (or destroyed) later. Corrections never overwrite
 * silently: the earlier values, the reason and who changed them go to `corrections`.
 */
#[Fillable([
    'client_id', 'branch_id', 'product_id', 'code', 'stage_code', 'hazard_code', 'limit_code', 'cls', 'limit',
    'value', 'time_value', 'conforms', 'within_limit', 'batch', 'note', 'employee_id', 'round_code', 'recorded_at',
    'recorded_by', 'immediate_action', 'disposition', 'quantity', 'release_disposition', 'release_note', 'released_by',
    'released_at', 'manager_note', 'noted_by', 'noted_at', 'corrections',
])]
class MonitoringReading extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'limit' => 'array',
            'value' => 'float',
            'time_value' => 'float',
            'conforms' => 'boolean',
            'within_limit' => 'boolean',
            'recorded_at' => 'datetime',
            'disposition' => ProductDisposition::class,
            'release_disposition' => ProductDisposition::class,
            'released_at' => 'datetime',
            'noted_at' => 'datetime',
            'corrections' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ClientBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ClientBranch::class, 'branch_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function releaser(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'released_by');
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function noter(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'noted_by');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Products held after a deviation and not released yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnHold(Builder $query): void
    {
        $query->where('disposition', ProductDisposition::Hold)->whereNull('released_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeDeviations(Builder $query): void
    {
        $query->where('within_limit', false);
    }

    public function isOnHold(): bool
    {
        return $this->disposition === ProductDisposition::Hold && $this->released_at === null;
    }

    public function pointKey(): string
    {
        return MonitoringPoint::keyOf($this->product_id, $this->stage_code, $this->hazard_code);
    }

    /**
     * The value as shown: "78 °C · 15 s", or conforms / does not conform for a written limit.
     */
    public function valueText(): string
    {
        $unit = $this->limit['unit'] ?? null;
        $parts = [];

        if ($this->value !== null) {
            $parts[] = trim(rtrim(rtrim(number_format($this->value, 3, '.', ''), '0'), '.').' '.$unit);
        }

        if ($this->time_value !== null) {
            $parts[] = trim(rtrim(rtrim(number_format($this->time_value, 3, '.', ''), '0'), '.').' '.($this->limit['tu'] ?? ''));
        }

        if ($parts === [] && $this->conforms !== null) {
            $parts[] = __($this->conforms ? 'monitoring.round.conforms' : 'monitoring.round.not_conforms');
        }

        return implode(' · ', $parts) ?: '—';
    }
}
