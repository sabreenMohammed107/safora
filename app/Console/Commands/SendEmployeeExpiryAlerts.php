<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Employees\ExpiryAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily (routes/console.php): tells each branch's owners and managers about employees' health
 * certificates and trainings that expire within the alert window, in 7 days, or have expired.
 */
#[Signature('safora:employees:expiry-alerts')]
#[Description('Notify companies about expiring health certificates and trainings')]
class SendEmployeeExpiryAlerts extends Command
{
    public function handle(ExpiryAlerts $alerts): int
    {
        $count = $alerts->run();
        $this->info("Alerted {$count} certificates / trainings.");

        return self::SUCCESS;
    }
}
