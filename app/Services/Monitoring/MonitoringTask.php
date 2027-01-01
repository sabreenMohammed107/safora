<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\MonitoringTaskState;
use App\Models\MonitoringReading;
use Carbon\CarbonImmutable;

/**
 * One due measurement of a control point: its time, the window a reading counts in, and where it stands.
 */
final class MonitoringTask
{
    public function __construct(
        public readonly MonitoringPointRow $point,
        public readonly CarbonImmutable $slot,
        public readonly CarbonImmutable $windowStart,
        public readonly CarbonImmutable $windowEnd,
        public readonly MonitoringTaskState $state,
        public readonly ?MonitoringReading $reading,
    ) {}

    public function time(): string
    {
        return $this->slot->format('H:i');
    }
}
