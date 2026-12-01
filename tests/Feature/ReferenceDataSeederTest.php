<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Sector;
use App\Models\SectorCategory;
use Database\Seeders\PlanSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\SectorCategorySeeder;
use Database\Seeders\SectorSeeder;
use Database\Seeders\StorageTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferenceDataSeederTest extends TestCase
{
    use RefreshDatabase;

    private const array REFERENCE_SEEDERS = [
        PlanSeeder::class,
        SectorSeeder::class,
        SectorCategorySeeder::class,
        StorageTypeSeeder::class,
        ProductSeeder::class,
    ];

    public function test_seeds_categories_sectors_and_products_idempotently(): void
    {
        $this->seed(self::REFERENCE_SEEDERS);
        $this->seed(self::REFERENCE_SEEDERS);

        $this->assertSame(7, SectorCategory::count());
        $this->assertSame(17, Sector::count());
        $this->assertSame(470, Product::count(), '360 from the main workbook + 110 merged new plans.');
        $this->assertSame('Dairy & Dairy Products', Sector::where('key', 'SEC-02')->firstOrFail()->getTranslation('name', 'en'));

        $product = Product::where('code', 'PRD-0001')->with(['sector', 'storageType'])->firstOrFail();
        $this->assertSame('مياه شرب معبأة', $product->getTranslation('name', 'ar'));
        $this->assertSame('WTR', $product->batch_code);
        $this->assertSame('SEC-01', $product->sector->key);
        $this->assertSame('UNSPECIFIED', $product->storageType->code);

        // Categories still name the prototype sectors; each maps to the workbook sector it merged into.
        $hospitals = SectorCategory::where('code', 'CAT-01')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['SEC-11', 'SEC-16', 'SEC-02', 'SEC-07', 'SEC-09'],
            $hospitals->sectors->pluck('key')->all(),
        );
        $this->assertFalse(SectorCategory::where('code', 'CAT-07')->value('active'));
    }

    public function test_client_allowed_sectors_follow_seeded_category(): void
    {
        $this->seed(self::REFERENCE_SEEDERS);
        $bakeries = SectorCategory::where('code', 'CAT-06')->firstOrFail();

        $client = Client::factory()->for($bakeries, 'category')->create();

        $this->assertEqualsCanonicalizing(
            ['SEC-04', 'SEC-05', 'SEC-06'],
            $client->allowedSectors()->pluck('key')->all(),
        );
    }
}
