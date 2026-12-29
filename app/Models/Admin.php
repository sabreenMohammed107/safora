<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AdminPermission;
use App\Models\Concerns\HasEnglishText;
use App\Models\Concerns\ManagesPasswords;
use Database\Factories\AdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * SAFORA staff account, authenticated through the "admin" guard. A super admin holds every
 * permission; other staff hold the permissions of their admin role. `is_super_admin`, `password`
 * flags and `must_change_password` are changed explicitly, never mass assigned from a form.
 *
 * The developer account (`is_developer`, set only by `php artisan safora:developer`) holds every
 * permission, is left out of every staff list and count, cannot be opened or changed by other staff,
 * and nothing it does is written to the audit trail or to clients' activity timelines.
 */
#[Fillable(['name', 'name_en', 'title', 'title_en', 'email', 'password', 'locale', 'admin_role_id', 'active'])]
#[Hidden(['password', 'remember_token'])]
class Admin extends Authenticatable
{
    /** @use HasFactory<AdminFactory> */
    use HasEnglishText, HasFactory, ManagesPasswords, Notifiable;

    /** Typed in one language, with an English version in `{field}_en` (HasEnglishText). */
    public const array ENGLISH_TEXT = ['name', 'title'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'is_super_admin' => 'boolean',
            'is_developer' => 'boolean',
            'active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<AdminRole, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class, 'admin_role_id');
    }

    public function hasPermission(AdminPermission $permission): bool
    {
        if (! $this->active) {
            return false;
        }

        return $this->is_developer || $this->is_super_admin || ($this->role?->grants($permission) ?? false);
    }

    /**
     * Staff accounts other people may see: everyone but the developer account.
     */
    #[Scope]
    protected function visible(Builder $query): Builder
    {
        return $query->where('is_developer', false);
    }

    #[Scope]
    protected function activeSuperAdmins(Builder $query): Builder
    {
        return $query->visible()->where('is_super_admin', true)->where('active', true);
    }
}
