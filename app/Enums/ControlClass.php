<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a significant hazard is controlled at a step (ISO 22000 §8.5.2): a critical control point,
 * an operational PRP, or still pending the team's decision.
 */
enum ControlClass: string
{
    case Ccp = 'CCP';
    case Oprp = 'OPRP';
    case Pending = 'pending';

    public function label(): string
    {
        return __('library.control_classes.'.$this->value);
    }
}
