<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Product;
use App\Services\Haccp\RawMaterialLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * HACCP center: the raw-material library as read-only cards (admin only).
 */
class RawMaterialLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_catalogue_lists_every_material_with_its_category_and_products(): void
    {
        $library = new RawMaterialLibrary;
        $catalogue = collect($library->catalogue());

        $this->assertCount(count($library->materials()), $catalogue);

        $water = $catalogue->firstWhere('key', 'WTR');
        $this->assertSame('water', $water['type']);
        $this->assertSame('ingredient', $water['role']);
        $this->assertContains('PRD-0002', $water['products'], 'Recipe 0002 is WTR:100.');
        $this->assertSame($library->categories()['water'], $water['nature']);
    }

    public function test_the_library_follows_the_page_language(): void
    {
        app()->setLocale('en');
        $water = (new RawMaterialLibrary)->row('WTR');

        $this->assertSame('Potable water', $water['name']);
        $this->assertSame('Water', $water['nature']);
        $this->assertStringNotContainsString('ماء', $water['storage']);

        app()->setLocale('ar');
        $this->assertSame('ماء صالح للشرب', (new RawMaterialLibrary)->row('WTR')['name']);
    }

    public function test_admins_with_the_haccp_permission_see_the_cards(): void
    {
        Product::factory()->create(['code' => 'PRD-0002', 'name' => ['ar' => 'مياه شرب معبأة', 'en' => 'Bottled water']]);

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get(route('admin.haccp.raw-materials.index'))
            ->assertOk()
            ->assertSee(__('haccp.raw_materials.title'))
            ->assertSee('ماء صالح للشرب')
            ->assertSee('مياه شرب معبأة')
            ->assertSee(route('admin.haccp.product-plans.show', 'PRD-0002'));

        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();
        $this->actingAs($viewer, 'admin');
        $this->get(route('admin.haccp.raw-materials.index'))->assertForbidden();
    }
}
