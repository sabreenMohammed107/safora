<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Permissions a SAFORA staff role can grant. Each value is also a Gate ability,
 * so routes use `can:clients.approve` and views use `@can('clients.approve')`.
 * Super admins (and the hidden developer account) hold every permission.
 */
enum AdminPermission: string
{
    case ClientsView = 'clients.view';
    case ClientsCreate = 'clients.create';
    case ClientsApprove = 'clients.approve';
    case ClientsSuspend = 'clients.suspend';
    case ClientsImpersonate = 'clients.impersonate';
    case ClientsDocuments = 'clients.documents';
    case ClientsAccounts = 'clients.accounts';
    case ClientsSectors = 'clients.sectors';

    case AgentsManage = 'agents.manage';

    case PlansManage = 'plans.manage';
    case CategoriesManage = 'categories.manage';

    case HaccpManage = 'haccp.manage';
    case IsoManage = 'iso.manage';

    case StaffManage = 'staff.manage';
    case RolesManage = 'roles.manage';
    case AuditView = 'audit.view';

    case MailboxTeam = 'mailbox.team';

    public function group(): string
    {
        return match ($this) {
            self::ClientsView, self::ClientsCreate, self::ClientsApprove, self::ClientsSuspend, self::ClientsImpersonate,
            self::ClientsDocuments, self::ClientsAccounts, self::ClientsSectors => 'clients',
            self::AgentsManage => 'agents',
            self::PlansManage, self::CategoriesManage => 'catalog',
            self::HaccpManage, self::IsoManage => 'content',
            self::StaffManage, self::RolesManage, self::AuditView => 'administration',
            self::MailboxTeam => 'mailbox',
        };
    }

    public function label(): string
    {
        return __('permissions.admin.'.$this->value);
    }

    /**
     * Permissions keyed by group, in declaration order.
     *
     * @return array<string, list<self>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $permission) {
            $groups[$permission->group()][] = $permission;
        }

        return $groups;
    }
}
