<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\ClientSource;
use App\Enums\ClientStatus;
use App\Enums\ClientUserRole;
use App\Enums\MonitoringApproval;
use App\Models\Concerns\HasEnglishText;
use App\Services\AuditLogger;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'company', 'company_en', 'cr_number', 'contact_name', 'contact_name_en', 'email', 'phone', 'logo_path', 'sector_category_id',
    'status', 'source', 'agent_id', 'requested_plan_id', 'requested_cycle', 'status_reason', 'registered_at', 'approved_at',
    'monitoring_approval', 'monitoring_approval_day',
])]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasEnglishText, HasFactory;

    /** Typed in one language, with an English version in `{field}_en` (HasEnglishText). */
    public const array ENGLISH_TEXT = ['company', 'contact_name'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
        'source' => 'website',
    ];

    /** Private disk of the company logo (`logo_path`). */
    public const string LOGO_DISK = 'local';

    /**
     * The logo as a data URI, so printed forms carry it without another request (null when there is none).
     */
    public function logoDataUri(): ?string
    {
        if ($this->logo_path === null) {
            return null;
        }

        $disk = Storage::disk(self::LOGO_DISK);

        if (! $disk->exists($this->logo_path)) {
            return null;
        }

        return 'data:'.($disk->mimeType($this->logo_path) ?: 'image/png').';base64,'.base64_encode((string) $disk->get($this->logo_path));
    }

    /**
     * Assign the public client code (CL-1001, CL-1002, ...) once the id is known.
     */
    protected static function booted(): void
    {
        static::created(function (Client $client): void {
            if ($client->code === null) {
                $client->forceFill(['code' => sprintf('CL-%d', 1000 + $client->id)])->saveQuietly();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ClientStatus::class,
            'source' => ClientSource::class,
            'requested_cycle' => BillingCycle::class,
            'registered_at' => 'datetime',
            'approved_at' => 'datetime',
            'monitoring_approval' => MonitoringApproval::class,
            'monitoring_approval_day' => 'integer',
        ];
    }

    /**
     * The agent who brought this client in (source "agent").
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The plan asked for at sign-up (by an agent); pre-fills the approval form.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function requestedPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'requested_plan_id');
    }

    /**
     * @return BelongsTo<SectorCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SectorCategory::class, 'sector_category_id');
    }

    /**
     * Sectors granted by an admin or added by the client on top of the category's sectors.
     *
     * @return BelongsToMany<Sector, $this, ClientSector>
     */
    public function extraSectors(): BelongsToMany
    {
        return $this->belongsToMany(Sector::class, 'client_sectors')
            ->using(ClientSector::class)
            ->withPivot('source')
            ->withTimestamps();
    }

    /**
     * All sectors the client may use: its category's sectors (resolved live, so category
     * edits apply immediately) plus its extra sectors.
     *
     * @return Builder<Sector>
     */
    public function allowedSectors(): Builder
    {
        return Sector::query()->where(function (Builder $query): void {
            $query->whereHas('categories', fn (Builder $category) => $category->whereKey($this->sector_category_id))
                ->orWhereHas('clients', fn (Builder $client) => $client->whereKey($this->getKey()));
        });
    }

    /**
     * @param  array<string, scalar|null>  $properties
     */
    public function logActivity(string $event, array $properties = [], ?Model $actor = null, ?string $actorName = null): ?ActivityLog
    {
        // Nothing the developer account does shows up anywhere, including clients' timelines.
        if (app(AuditLogger::class)->isDeveloperActing($actor)) {
            return null;
        }

        // An admin working in the portal through their support account is shown as the admin.
        $actor = app(AuditLogger::class)->asAdmin($actor);

        $log = new ActivityLog([
            'event' => $event,
            'properties' => $properties ?: null,
            'actor_name' => $actorName ?? self::typedName($actor) ?? 'system',
        ]);

        $log->actor()->associate($actor);

        return $this->activityLogs()->save($log);
    }

    /**
     * The name of a person as typed (stored copies keep what was typed; English is read from the record).
     */
    public static function typedName(?Model $person): ?string
    {
        if ($person === null) {
            return null;
        }

        return method_exists($person, 'typed') ? $person->typed('name') : $person->getAttribute('name');
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * The client's current subscription (a client is on a single plan at a time).
     *
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany('start_date');
    }

    /**
     * @return HasMany<ClientBranch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(ClientBranch::class);
    }

    /**
     * @return HasMany<ClientUser, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(ClientUser::class)->whereNull('admin_id')->whereNull('agent_id');
    }

    /**
     * SAFORA admins' hidden accounts for opening this company's portal (not company users).
     *
     * @return HasMany<ClientUser, $this>
     */
    public function supportAccounts(): HasMany
    {
        return $this->hasMany(ClientUser::class)->where(fn ($query) => $query->whereNotNull('admin_id')->orWhereNotNull('agent_id'));
    }

    /**
     * @return HasMany<ClientRole, $this>
     */
    public function roles(): HasMany
    {
        return $this->hasMany(ClientRole::class);
    }

    /**
     * The company manager account (the first owner created at registration).
     *
     * @return HasOne<ClientUser, $this>
     */
    public function owner(): HasOne
    {
        return $this->hasOne(ClientUser::class)->whereNull('admin_id')->whereNull('agent_id')->where('role', ClientUserRole::Owner)->oldestOfMany();
    }

    public function nextBranchCode(): string
    {
        $highest = $this->branches()->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 3))
            ->max() ?? 0;

        return sprintf('BR-%02d', $highest + 1);
    }

    /**
     * @return HasMany<RawMaterial, $this>
     */
    public function rawMaterials(): HasMany
    {
        return $this->hasMany(RawMaterial::class);
    }

    /**
     * @return HasMany<PackagingMaterial, $this>
     */
    public function packagingMaterials(): HasMany
    {
        return $this->hasMany(PackagingMaterial::class);
    }

    /**
     * @return HasMany<ClientDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ClientDocument::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class)->latest('created_at');
    }

    #[Scope]
    protected function withStatus(Builder $query, ClientStatus $status): Builder
    {
        return $query->where('status', $status);
    }

    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $inner) => $inner
            ->where('company', 'like', $like)
            ->orWhere('company_en', 'like', $like)
            ->orWhere('code', 'like', $like)
            ->orWhere('cr_number', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('contact_name', 'like', $like));
    }
}
