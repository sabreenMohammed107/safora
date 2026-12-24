<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ViolationStatus;
use Database\Factories\ViolationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A food-safety violation reported in a branch (portal «المخالفات», code VIO-0001 per company). Photos and
 * videos are on the private disk, listed in `media`; the manager closes it with the corrective action.
 *
 * @property list<array{path: string, name: string, mime: string, size: int}>|null $media
 */
#[Fillable([
    'client_id', 'branch_id', 'code', 'violator_number', 'occurred_at', 'location', 'description',
    'immediate_action', 'media', 'status', 'reported_by', 'corrective_action', 'resolved_by', 'resolved_at',
])]
class Violation extends Model
{
    /** @use HasFactory<ViolationFactory> */
    use HasFactory;

    public const string DISK = 'local';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'resolved_at' => 'datetime',
            'media' => 'array',
            'status' => ViolationStatus::class,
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
     * @return BelongsTo<ClientBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ClientBranch::class, 'branch_id');
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'reported_by');
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'resolved_by');
    }

    public function isOpen(): bool
    {
        return $this->status === ViolationStatus::Open;
    }

    /**
     * Whether a stored file is a video (otherwise an image).
     *
     * @param  array{mime: string}  $file
     */
    public static function isVideo(array $file): bool
    {
        return str_starts_with($file['mime'], 'video/');
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('status', ViolationStatus::Open);
    }
}
