<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a client asked SAFORA to add (Sprint 8). A product request carries the requested name,
 * sector, description and reason in `payload`; once approved the new product is added to the branch
 * that asked for it (01_ADMIN.md · الطلبات).
 *
 * @property array{name: string, sector_id: int, description: string, reason: string} $payload
 */
#[Fillable([
    'client_id', 'branch_id', 'type', 'payload', 'status', 'requested_by', 'reviewed_by', 'reviewed_at',
    'review_note', 'product_id',
])]
class ClientRequest extends Model
{
    public const string TYPE_PRODUCT = 'product';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => RequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * Keeps Arabic readable in the stored JSON.
     *
     * @param  int  $flags
     */
    protected function asJson(mixed $value, $flags = 0): string|false
    {
        return json_encode($value, $flags | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * @return BelongsTo<ClientBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ClientBranch::class, 'branch_id');
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'requested_by');
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sector(): ?Sector
    {
        return Sector::find($this->payload['sector_id'] ?? null);
    }

    public function isPending(): bool
    {
        return $this->status === RequestStatus::Pending;
    }

    #[Scope]
    protected function products(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_PRODUCT);
    }

    #[Scope]
    protected function pending(Builder $query): Builder
    {
        return $query->where('status', RequestStatus::Pending);
    }
}
