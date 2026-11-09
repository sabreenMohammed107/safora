<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A branch HACCP plan's state: being built, or approved by the HACCP team.
 */
enum HaccpPlanStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';

    public function label(): string
    {
        return __('haccp_plan.status.'.$this->value);
    }
}
