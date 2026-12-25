<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Models\Admin;
use App\Models\Agent;
use App\Models\ClientUser;
use Illuminate\Database\Eloquent\Model;

/**
 * Who a mailbox person is (admin, agent login or company user): area, display name and a short line
 * under the name.
 */
final class MailPeople
{
    /**
     * "admin", "agent" or "portal": the area (route prefix) whose mailbox this person uses.
     */
    public static function area(Model $person): string
    {
        return match (true) {
            $person instanceof Admin => 'admin',
            $person instanceof Agent => 'agent',
            default => 'portal',
        };
    }

    public static function key(Model $person): string
    {
        return $person->getMorphClass().':'.$person->getKey();
    }

    public static function name(?Model $person): string
    {
        return $person?->getAttribute('name') ?? __('mailbox.unknown_person');
    }

    /**
     * Company and branch for a company user, the agency for an agent, «SAFORA» for an admin.
     */
    public static function detail(?Model $person): string
    {
        return match (true) {
            $person instanceof Admin => __('mailbox.safora'),
            $person instanceof Agent => __('mailbox.agent_detail', ['agency' => $person->isMain() ? $person->name : ($person->parent?->name ?? '')]),
            $person instanceof ClientUser => trim(($person->client?->company ?? '').($person->branch ? ' · '.$person->branch->name : ''), ' ·'),
            default => '',
        };
    }

    public static function initials(?Model $person): string
    {
        $parts = preg_split('/\s+/u', trim(self::name($person))) ?: [];

        return mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1);
    }

    /**
     * Whether this person may use the mailbox at all right now.
     */
    public static function canUse(Model $person): bool
    {
        return match (true) {
            $person instanceof Admin => (bool) $person->active,
            $person instanceof Agent => $person->canSignIn(),
            $person instanceof ClientUser => (bool) $person->active && ! $person->isSupportAccount(),
            default => false,
        };
    }
}
