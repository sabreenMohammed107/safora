<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Review state of a client request (product request, Sprint 8).
 */
enum RequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __('requests.status.'.$this->value);
    }
}
