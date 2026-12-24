<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A reported violation is open until the manager records the corrective action.
 */
enum ViolationStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return __('violations.status.'.$this->value);
    }
}
