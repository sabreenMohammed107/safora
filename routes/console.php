<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the server cron: * * * * * php artisan schedule:run (CLAUDE.md §9b).
Schedule::command('safora:employees:expiry-alerts')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('safora:monitoring:alerts')->everyFifteenMinutes()->withoutOverlapping();
