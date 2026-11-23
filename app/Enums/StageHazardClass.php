<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How the hazard expected at a template stage is controlled by default: a critical control point,
 * an operational PRP, or the prerequisite programmes alone.
 */
enum StageHazardClass: string
{
    case Ccp = 'CCP';
    case Oprp = 'OPRP';
    case Prp = 'PRP';

    public function label(): string
    {
        return __('reference.classes.'.$this->value);
    }

    /**
     * Tailwind classes for the badge of this class.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Ccp => 'bg-rose-soft text-rose-deep',
            self::Oprp => 'bg-amber-soft text-amber-deep',
            self::Prp => 'bg-teal-soft text-teal-deep',
        };
    }
}
