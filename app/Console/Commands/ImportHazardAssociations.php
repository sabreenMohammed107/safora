<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Hazard;
use App\Services\Haccp\HazardAssociationImporter;
use Database\Seeders\HazardLibrarySeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Adds the standard hazard associations (from the critical limits and the sector-category baseline) that
 * are still missing — for example after new limits, sectors or categories were added. Never overwrites.
 */
#[Signature('haccp:hazards:associate')]
#[Description('Create the missing standard hazard associations from critical limits and sector categories')]
class ImportHazardAssociations extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(HazardAssociationImporter $importer): int
    {
        if (! Hazard::query()->exists()) {
            $this->error('The hazard library is empty. Run: php artisan db:seed --class='.class_basename(HazardLibrarySeeder::class));

            return self::FAILURE;
        }

        ['limits' => $limits, 'baseline' => $baseline] = $importer->import();

        $this->info("Created {$limits} associations from critical limits and {$baseline} sector-category baseline associations.");

        return self::SUCCESS;
    }
}
