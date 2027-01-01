<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How often a control point is measured. The branch's round times give the clock: «كل جولة» at every
 * round, «كل X ساعة» from the first round to the last, «يومياً» at the first round, «أسبوعياً» at the
 * first round of one weekday.
 */
enum MonitoringFrequency: string
{
    case Round = 'round';
    case Hours = 'hours';
    case Daily = 'daily';
    case Weekly = 'weekly';

    public function label(?int $hours = null): string
    {
        return trans_choice('monitoring.frequency.'.$this->value, $hours ?? 2, ['hours' => $hours ?? 2]);
    }
}
