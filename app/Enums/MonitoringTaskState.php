<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where one due measurement stands: done (within the limit or a deviation), not due yet, due now, late
 * (past the branch's grace minutes) or missed (its window closed with no reading).
 */
enum MonitoringTaskState: string
{
    case Done = 'done';
    case Deviation = 'deviation';
    case Upcoming = 'upcoming';
    case Due = 'due';
    case Late = 'late';
    case Missed = 'missed';

    public function label(): string
    {
        return __('monitoring.state.'.$this->value);
    }

    public function isDone(): bool
    {
        return $this === self::Done || $this === self::Deviation;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Done => 'bg-emerald-soft text-emerald-deep',
            self::Deviation => 'bg-rose-soft text-rose-deep',
            self::Upcoming => 'bg-canvas text-ink/60',
            self::Due => 'bg-amber-soft text-amber-deep',
            self::Late => 'bg-rose text-white',
            self::Missed => 'bg-ink text-white',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Done => 'fa-circle-check',
            self::Deviation => 'fa-circle-xmark',
            self::Upcoming => 'fa-clock',
            self::Due => 'fa-hourglass-half',
            self::Late => 'fa-triangle-exclamation',
            self::Missed => 'fa-ban',
        };
    }
}
