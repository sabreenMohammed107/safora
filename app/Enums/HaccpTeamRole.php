<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A member's role in the branch's HACCP team (the multidisciplinary team of Codex step 1).
 * A branch has at most one team leader.
 */
enum HaccpTeamRole: string
{
    case Leader = 'leader';
    case ProcessExpert = 'process_expert';
    case Quality = 'quality';
    case Maintenance = 'maintenance';
    case Purchasing = 'purchasing';
    case Management = 'management';
    case Other = 'other';

    public function label(): string
    {
        return __('team.roles.'.$this->value);
    }
}
