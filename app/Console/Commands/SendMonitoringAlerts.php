<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Monitoring\MonitoringAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every 15 minutes (routes/console.php): late monitoring readings, products on hold for a day, and sign-offs
 * the company chose that are overdue.
 */
#[Signature('safora:monitoring:alerts')]
#[Description('Remind quality officers, managers and owners about late readings, holds and sign-offs')]
class SendMonitoringAlerts extends Command
{
    public function handle(MonitoringAlerts $alerts): int
    {
        $count = $alerts->run();
        $this->info("Sent {$count} monitoring alerts.");

        return self::SUCCESS;
    }
}
