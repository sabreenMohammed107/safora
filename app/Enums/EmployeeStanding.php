<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a certificate, a training or a whole employee stands against today's date. Cases are ordered
 * from worst to best: `worst()` picks the first that applies.
 */
enum EmployeeStanding: string
{
    case Missing = 'missing';
    case Expired = 'expired';
    case Expiring = 'expiring';
    case Valid = 'valid';

    public function label(): string
    {
        return __('employees.standing.'.$this->value);
    }

    public function isProblem(): bool
    {
        return $this === self::Missing || $this === self::Expired;
    }

    /**
     * Tailwind classes for a pill or a matrix cell.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Valid => 'bg-emerald-soft text-emerald-deep',
            self::Expiring => 'bg-amber-soft text-amber-deep',
            self::Expired, self::Missing => 'bg-rose-soft text-rose-deep',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Valid => 'fa-circle-check',
            self::Expiring => 'fa-clock',
            self::Expired => 'fa-circle-xmark',
            self::Missing => 'fa-circle-exclamation',
        };
    }

    /**
     * @param  iterable<self>  $standings
     */
    public static function worst(iterable $standings): self
    {
        $rank = array_flip(array_map(fn (self $case): string => $case->value, self::cases()));
        $worst = self::Valid;

        foreach ($standings as $standing) {
            if ($rank[$standing->value] < $rank[$worst->value]) {
                $worst = $standing;
            }
        }

        return $worst;
    }
}
