<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Whether the company's managers sign off the monitoring records, and how often (chosen by the owner).
 * With none, a day's records lock by themselves when the day ends.
 */
enum MonitoringApproval: string
{
    case None = 'none';
    case Daily = 'daily';
    case Weekly = 'weekly';

    public function label(): string
    {
        return __('monitoring.approval.'.$this->value);
    }
}
