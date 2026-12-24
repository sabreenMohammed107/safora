<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How a subscription was paid: the client confirmed a bank transfer from the portal, an admin
 * recorded the payment by hand, or the subscription predates payment tracking.
 */
enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case Manual = 'manual';
    case Legacy = 'legacy';

    public function label(): string
    {
        return __('common.payment_methods.'.$this->value);
    }
}
