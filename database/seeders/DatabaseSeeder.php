<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PlanSeeder::class,
            SectorSeeder::class,
            SectorCategorySeeder::class,
            ProductSeeder::class,
            HaccpProgramSeeder::class,
            HaccpFormSeeder::class,
            HaccpLibrarySeeder::class,
            HazardLibrarySeeder::class,
            AdminSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call([DemoClientSeeder::class, DemoStaffSeeder::class, DemoHaccpPlanSeeder::class]);
        }
    }
}
