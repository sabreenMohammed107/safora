<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClientStatus;
use App\Models\Concerns\ManagesPasswords;
use Database\Factories\AgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * A sales agent, authenticated through the "agent" guard at /agent. Created by SAFORA admins; brings in
 * clients through a referral link (/r/{referral_code}) or by adding them, and manages their branches and
 * users. Only admins approve, reject or suspend clients. Agents are deactivated, never deleted.
 * `password` flags and `must_change_password` are changed explicitly, never mass assigned from a form.
 */
#[Fillable(['name', 'email', 'phone', 'city', 'notes', 'locale', 'active'])]
#[Hidden(['password', 'remember_token'])]
class Agent extends Authenticatable
{
    /** @use HasFactory<AgentFactory> */
    use HasFactory, ManagesPasswords, Notifiable;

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
        ];
    }

    /**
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
