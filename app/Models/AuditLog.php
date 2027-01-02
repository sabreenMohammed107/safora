<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * One entry of the system-wide audit trail, written by App\Services\AuditLogger: a sign-in or sign-out,
 * a registration, or an insert, update or delete of any model. Entries are append-only: once written
 * they cannot be changed or deleted through the application.
 */
#[Fillable([
    'area', 'actor_type', 'actor_id', 'actor_name', 'impersonator_name', 'event', 'subject_type', 'subject_id',
    'subject_label', 'client_id', 'details', 'ip_address', 'user_agent', 'method', 'url', 'batch',
])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public const string AREA_ADMIN = 'admin';

    public const string AREA_PORTAL = 'portal';

    public const string AREA_PUBLIC = 'public';

    public const string AREA_AGENT = 'agent';

    /** Events in the order the filter lists them. */
    public const array EVENTS = [
        'login', 'logout', 'login_failed', 'impersonated', 'impersonation_ended', 'password_viewed', 'registered', 'created', 'updated', 'deleted', 'restored',
    ];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn (): never => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * The subject's kind in the current language ("Branch", "فرع"), falling back to its class name.
     */
    public function subjectName(): ?string
    {
        if ($this->subject_type === null) {
            return null;
        }

        $base = class_basename($this->subject_type);
        $key = 'audit.models.'.$base;

        return __($key) !== $key ? __($key) : Str::headline($base);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $inner) => $inner
            ->where('actor_name', 'like', $like)
            ->orWhere('impersonator_name', 'like', $like)
            ->orWhere('subject_label', 'like', $like)
            ->orWhere('ip_address', 'like', $like));
    }
}
