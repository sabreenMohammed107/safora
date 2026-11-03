<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClientPermission;
use App\Models\ClientRole;
use App\Models\ClientUser;

/**
 * Company-level roles. A role is only ever visible to users of its own company.
 */
class ClientRolePolicy
{
    public function viewAny(ClientUser $actor): bool
    {
        return $actor->hasPermission(ClientPermission::RolesManage);
    }

    public function create(ClientUser $actor): bool
    {
        return $actor->hasPermission(ClientPermission::RolesManage);
    }

    /**
     * Non-owners may only edit roles whose (plan-available) permissions they hold themselves.
     */
    public function update(ClientUser $actor, ClientRole $role): bool
    {
        return $actor->hasPermission(ClientPermission::RolesManage) && $role->isWithinPermissionsOf($actor);
    }

    /**
     * Giving the role to an account: only roles within the actor's own permissions.
     */
    public function assign(ClientUser $actor, ClientRole $role): bool
    {
        return $actor->hasPermission(ClientPermission::UsersManage) && $role->isWithinPermissionsOf($actor);
    }

    public function delete(ClientUser $actor, ClientRole $role): bool
    {
        return $this->update($actor, $role) && ! $role->users()->exists();
    }
}
