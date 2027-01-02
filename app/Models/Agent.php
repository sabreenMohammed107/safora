<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClientStatus;
use App\Models\Concerns\HasEnglishText;
use App\Models\Concerns\ManagesPasswords;
use Database\Factories\AgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * A sales agent, authenticated through the "agent" guard at /agent. Created by SAFORA admins; brings in
 * clients through a referral link (/r/{referral_code}) or by adding them, and manages their branches and
 * users. Only admins approve, reject or suspend clients. Agents are deactivated, never deleted.
 * A main account (`parent_id` null) is the agency: it owns the clients (`clients.agent_id`) and adds team
 * members (`parent_id` = the main account), who sign in on their own and work on all the agency's clients.
 * `password` flags and `must_change_password` are changed explicitly, never mass assigned from a form.
 */
#[Fillable(['name', 'name_en', 'email', 'phone', 'city', 'city_en', 'notes', 'locale', 'active'])]
#[Hidden(['password', 'readable_password', 'remember_token'])]
class Agent extends Authenticatable
{
    /** @use HasFactory<AgentFactory> */
    use HasEnglishText, HasFactory, ManagesPasswords, Notifiable;

    /** Typed in one language, with an English version in `{field}_en` (HasEnglishText). */
    public const array ENGLISH_TEXT = ['name', 'city'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'active' => true,
        'locale' => 'ar',
    ];

    /**
     * Assign the referral code before saving and the public code (AG-001, AG-002, ...) once the id is known.
     */
    protected static function booted(): void
    {
        static::creating(function (Agent $agent): void {
            $agent->referral_code ??= self::newReferralCode();
        });

        static::created(function (Agent $agent): void {
            if ($agent->code === null) {
                $agent->forceFill(['code' => sprintf('AG-%03d', $agent->id)])->saveQuietly();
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
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'active' => 'boolean',
            'last_login_at' => 'datetime',
            'parent_id' => 'integer',
        ];
    }

    protected function allowsReadablePassword(): bool
    {
        return true;
    }

    /**
     * The main account of a team member.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'parent_id');
    }

    /**
     * The team members of a main account.
     *
     * @return HasMany<Agent, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(Agent::class, 'parent_id');
    }

    public function isMain(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * The agency this login works for: the main account itself, or a member's main account.
     */
    public function agency(): Agent
    {
        return $this->isMain() ? $this : $this->parent;
    }

    /**
     * Active, and for a team member also an active main account.
     */
    public function canSignIn(): bool
    {
        return $this->active && ($this->isMain() || $this->parent?->active === true);
    }

    public function agencyId(): int
    {
        return (int) ($this->parent_id ?? $this->getKey());
    }

    /**
     * The main account and its members, active ones only.
     *
     * @return Collection<int, Agent>
     */
    public function activeTeam(): Collection
    {
        return self::query()->active()
            ->where(fn (Builder $query) => $query->whereKey($this->agencyId())->orWhere('parent_id', $this->agencyId()))
            ->get();
    }

    /**
     * Clients linked to this account. Members have none of their own: use agency()->clients().
     *
     * @return HasMany<Client, $this>
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    /**
     * The public sign-up page that links new registrations to this agent.
     */
    public function referralUrl(): string
    {
        return route('referral', $this->referral_code);
    }

    /**
     * Client counts by status (pending, active, suspended, rejected) plus the total.
     *
     * @return array<string, int>
     */
    public function clientCounts(): array
    {
        $counts = $this->clients()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $result = [];
        foreach (ClientStatus::cases() as $status) {
            $result[$status->value] = (int) $counts->get($status->value, 0);
        }

        return ['all' => array_sum($result), ...$result];
    }

    /**
     * Main accounts (agencies), without team members.
     */
    #[Scope]
    protected function main(Builder $query): void
    {
        $query->whereNull('parent_id');
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $inner) => $inner
            ->where('name', 'like', $like)
            ->orWhere('name_en', 'like', $like)
            ->orWhere('code', 'like', $like)
            ->orWhere('email', 'like', $like)
            ->orWhere('phone', 'like', $like)
            ->orWhere('city', 'like', $like));
    }

    private static function newReferralCode(): string
    {
        do {
            $code = Str::lower(Str::random(8));
        } while (self::query()->where('referral_code', $code)->exists());

        return $code;
    }
}
