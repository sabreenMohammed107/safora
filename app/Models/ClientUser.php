<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClientPermission;
use App\Enums\ClientStatus;
use App\Enums\ClientUserRole;
use App\Enums\PortalBlock;
use App\Models\Concerns\HasEnglishText;
use App\Models\Concerns\ManagesPasswords;
use App\Services\AuditLogger;
use Database\Factories\ClientUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A client company's portal account, authenticated through the "client" guard.
 * Owners have no branch_id and hold every permission their plan allows; members belong to
 * exactly one branch and hold the permissions of their client role (also bounded by the plan).
 * Rows with `admin_id` (a SAFORA admin) or `agent_id` (the company's sales agent) are hidden support
 * accounts (see supportAccountFor()); they are left out of Client::users() (scope companyUsers()), so
 * company lists, owner rules and plan limits never see them.
 */
#[Fillable(['client_id', 'branch_id', 'extra_branch_ids', 'client_role_id', 'name', 'name_en', 'email', 'role', 'password', 'locale', 'active'])]
#[Hidden(['password', 'readable_password', 'remember_token'])]
class ClientUser extends Authenticatable
{
    /** @use HasFactory<ClientUserFactory> */
    use HasEnglishText, HasFactory, ManagesPasswords, Notifiable;

    /** Typed in one language, with an English version in `{field}_en` (HasEnglishText). */
    public const array ENGLISH_TEXT = ['name'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ClientUserRole::class,
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'active' => 'boolean',
            'last_login_at' => 'datetime',
            'admin_id' => 'integer',
            'agent_id' => 'integer',
            'extra_branch_ids' => 'array',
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
     * @return BelongsTo<ClientRole, $this>
     */
    public function clientRole(): BelongsTo
    {
        return $this->belongsTo(ClientRole::class);
    }

    /**
     * The SAFORA admin this hidden support account belongs to (null for the company's own users).
     *
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    /**
     * The sales agent this hidden support account belongs to (null for the company's own users).
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * The company's own users: no admin or agent support accounts.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function companyUsers(Builder $query): void
    {
        $query->whereNull('admin_id')->whereNull('agent_id');
    }

    /**
     * An admin's or agent's own account inside the company, used when they open the company's portal. It
     * holds the owner's access, is hidden from the company's user lists and limits, and cannot sign in
     * from the portal.
     */
    public function isSupportAccount(): bool
    {
        return $this->admin_id !== null || $this->agent_id !== null;
    }

    /**
     * Support accounts never sign in with a password, so theirs is never kept.
     */
    protected function allowsReadablePassword(): bool
    {
        return ! $this->isSupportAccount();
    }

    /**
     * The admin or agent behind this support account (null for the company's own users).
     */
    public function supportPerson(): Admin|Agent|null
    {
        return match (true) {
            $this->admin_id !== null => $this->admin,
            $this->agent_id !== null => $this->agent,
            default => null,
        };
    }

    /**
     * The admin's or agent's support account in the company, created on first use and kept in step with
     * their name and language. Not audited itself: the "opened the portal" entry already records the visit.
     */
    public static function supportAccountFor(Client $client, Admin|Agent $person): self
    {
        $column = $person instanceof Agent ? 'agent_id' : 'admin_id';
        $account = self::query()->where('client_id', $client->getKey())->where($column, $person->getKey())->first()
            ?? new self(['client_id' => $client->getKey()]);

        $account->fill([
            'name' => $person->typed('name'),
            'name_en' => $person->name_en,
            'email' => $person instanceof Agent
                ? sprintf('support-agent-%d-%d@safora.invalid', $person->getKey(), $client->getKey())
                : sprintf('support-%d-%d@safora.invalid', $person->getKey(), $client->getKey()),
            'role' => ClientUserRole::Owner,
            'branch_id' => null,
            'client_role_id' => null,
            'locale' => $person->locale ?? 'ar',
            'active' => true,
        ]);
        $account->{$column} = $person->getKey();

        if (! $account->exists) {
            $account->assignOwnPassword(self::generatePassword().self::generatePassword());
        }

        if ($account->isDirty()) {
            app(AuditLogger::class)->withoutAuditing(fn (): bool => $account->save());
        }

        return $account;
    }

    public function isOwner(): bool
    {
        return $this->role === ClientUserRole::Owner;
    }

    public function roleLabel(): string
    {
        return $this->isOwner() ? $this->role->label() : ($this->clientRole?->displayName() ?? $this->role->label());
    }

    public function hasPermission(ClientPermission $permission): bool
    {
        if (! $permission->isAvailableOn($this->client->subscription?->plan)) {
            return false;
        }

        return $this->isOwner() || ($this->clientRole?->grants($permission) ?? false);
    }

    /**
     * Every permission this user effectively holds right now.
     *
     * @return list<ClientPermission>
     */
    public function permissions(): array
    {
        return array_values(array_filter(ClientPermission::cases(), $this->hasPermission(...)));
    }

    /**
     * Active branches this user may open: all of the company's for an owner, otherwise only their own.
     *
     * @return HasMany<ClientBranch, Client>
     */
    public function accessibleBranches(): HasMany
    {
        $branches = $this->client->branches()->active()->orderBy('code');

        return $this->isOwner() ? $branches : $branches->whereKey($this->memberBranchIds());
    }

    /**
     * A member's own branch first, then the extra branches they also cover (e.g. a quality officer).
     *
     * @return list<int>
     */
    public function memberBranchIds(): array
    {
        return array_values(array_unique(array_filter([(int) $this->branch_id, ...array_map('intval', $this->extra_branch_ids ?? [])])));
    }

    /**
     * Whether this user works in the branch: owners in all of them, members in their own and extra ones.
     */
    public function coversBranch(int $branchId): bool
    {
        return $this->isOwner() || in_array($branchId, $this->memberBranchIds(), true);
    }

    /**
     * Why the portal is closed to this user, or null when it is open.
     * An admin impersonating the owner bypasses the user's own inactive flag only.
     */
    public function portalBlock(bool $impersonated = false): ?PortalBlock
    {
        $client = $this->client;

        $statusBlock = match ($client->status) {
            ClientStatus::Pending => PortalBlock::Pending,
            ClientStatus::Rejected => PortalBlock::Rejected,
            ClientStatus::Suspended => PortalBlock::Suspended,
            ClientStatus::Active => null,
        };

        return match (true) {
            $statusBlock !== null => $statusBlock,
            $client->subscription === null => PortalBlock::NoPlan,
            $client->subscription->isExpired() => PortalBlock::Expired,
            // Approved but not paid yet: the payment screen (an admin or agent visit is never held there).
            ! $impersonated && ! $client->subscription->isPaid() => PortalBlock::Unpaid,
            ! $impersonated && ! $this->active => PortalBlock::UserInactive,
            ! $this->accessibleBranches()->exists() => PortalBlock::NoBranch,
            default => null,
        };
    }
}
