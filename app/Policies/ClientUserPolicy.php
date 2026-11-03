<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClientPermission;
use App\Models\ClientUser;

/**
 * Company managers (and employees with users.manage) managing their own company's accounts.
 * Only an owner may create or change another owner. A non-owner may only manage members whose
 * role is within their own permissions (and only hand out such roles, see ClientRolePolicy::assign),
 * so users.manage can never be used to gain — or take over an account with — more access.
 */
class ClientUserPolicy
{
    public function viewAny(ClientUser $actor): bool
    {
        return $actor->hasPermission(ClientPermission::UsersManage);
    }

    public function create(ClientUser $actor): bool
    {
        return $actor->hasPermission(ClientPermission::UsersManage);
    }

    public function update(ClientUser $actor, ClientUser $member): bool
    {
        if (! $actor->hasPermission(ClientPermission::UsersManage) || $member->client_id !== $actor->client_id) {
            return false;
        }

        if ($actor->isOwner() || $member->is($actor)) {
            return true;
        }

        return ! $member->isOwner() && ($member->clientRole?->isWithinPermissionsOf($actor) ?? true);
    }

    /**
     * Issuing a temporary password or (de)activating; people change their own password and
     * cannot lock themselves out.
     */
    public function manageAccess(ClientUser $actor, ClientUser $member): bool
    {
        return ! $member->is($actor) && $this->update($actor, $member);
    }

    public function appointOwner(ClientUser $actor): bool
    {
        return $actor->isOwner();
    }
}
