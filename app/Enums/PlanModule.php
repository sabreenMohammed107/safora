<?php

declare(strict_types=1);

namespace App\Enums;

enum PlanModule: string
{
    case Prp = 'prp';
    case Haccp = 'haccp';
    case Ccp = 'ccp';
    case Limits = 'limits';
    case Trace = 'trace';
    case Sops = 'sops';
    case Monthly = 'monthly';
    case Forms = 'forms';
    case Incidents = 'incidents';
    case Iso = 'iso';

    public function label(): string
    {
        return __('common.modules.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Prp => 'fa-layer-group',
            self::Haccp => 'fa-diagram-project',
            self::Ccp => 'fa-crosshairs',
            self::Limits => 'fa-temperature-half',
            self::Trace => 'fa-route',
            self::Sops => 'fa-file-signature',
            self::Monthly => 'fa-calendar-days',
            self::Forms => 'fa-table-list',
            self::Incidents => 'fa-triangle-exclamation',
            self::Iso => 'fa-award',
        };
    }

    /**
     * Modules bundled with the HACCP plan.
     *
     * @return list<self>
     */
    public static function haccp(): array
    {
        return [self::Prp, self::Haccp, self::Ccp, self::Limits, self::Trace];
    }
}
