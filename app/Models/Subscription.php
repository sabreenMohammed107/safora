<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\PaymentMethod;
use Carbon\CarbonInterface;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['client_id', 'plan_id', 'cycle', 'discount', 'start_date', 'end_date', 'paid_at', 'payment_method', 'paid_amount', 'payment_reference'])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cycle' => BillingCycle::class,
            'discount' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'paid_at' => 'datetime',
            'payment_method' => PaymentMethod::class,
            'paid_amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function isExpired(?CarbonInterface $on = null): bool
    {
        return $this->end_date->lt(($on ?? now())->startOfDay());
    }

    /**
     * The portal opens only once the subscription is paid (confirmed by the client or recorded by an admin).
     */
    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * The reference the client writes on the bank transfer, e.g. CL-1001-12.
     */
    public function transferReference(): string
    {
        return $this->client->code.'-'.$this->getKey();
    }
}
