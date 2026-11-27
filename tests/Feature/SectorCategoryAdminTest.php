<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Client;
use App\Models\Sector;
use App\Models\SectorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Client center · sector categories (11_ClientCenter "تصنيفات القطاعات"): the shared client-center tabs,
 * adding / editing a category with its sectors, toggling it, and the delete guard for categories in use.
 */
class SectorCategoryAdminTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    public function test_client_center_pages_share_the_tab_bar(): void
    {
        $this->signIn();

        foreach (['admin.clients.index', 'admin.requests.index', 'admin.categories.index', 'admin.plans.index'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee(route('admin.clients.index'), false)
                ->assertSee(route('admin.requests.index'), false)
                ->assertSee(route('admin.categories.index'), false)
                ->assertSee(route('admin.plans.index'), false);
        }
    }

    public function test_tabs_hide_pages_the_staff_member_cannot_open(): void
    {
        $role = AdminRole::factory()->granting([AdminPermission::ClientsView->value])->create();
        $this->actingAs(Admin::factory()->withRole($role)->create(), 'admin');

        $this->get(route('admin.clients.index'))->assertOk()
            ->assertDontSee(route('admin.categories.index'), false)
            ->assertDontSee(route('admin.plans.index'), false);

        $this->get(route('admin.categories.index'))->assertForbidden();
    }

    public function test_index_lists_categories_with_sectors_and_client_counts(): void
    {
        $this->signIn();
        $sector = Sector::factory()->create(['name' => ['ar' => 'الألبان ومنتجاتها']]);
        $category = SectorCategory::factory()->create(['name' => ['ar' => 'مستشفيات', 'en' => 'Hospitals']]);
        $category->sectors()->attach($sector);
        Client::factory()->count(2)->create(['sector_category_id' => $category->id]);

        $this->get(route('admin.categories.index'))->assertOk()
            ->assertSeeText('مستشفيات')
            ->assertSeeText('الألبان ومنتجاتها');
    }

    public function test_admin_adds_and_edits_a_category(): void
    {
        $this->signIn();
        SectorCategory::factory()->create(['code' => 'CAT-07']);
        [$dairy, $meat] = Sector::factory()->count(2)->create();

        $this->post(route('admin.categories.store'), [
            'name' => ['ar' => 'مدارس', 'en' => 'Schools'],
            'icon' => 'fa-school',
            'active' => '1',
            'sectors' => [$dairy->id],
        ])->assertRedirect(route('admin.categories.index'));

        $category = SectorCategory::query()->where('code', 'CAT-08')->firstOrFail();
        $this->assertSame('مدارس', $category->getTranslation('name', 'ar'));
        $this->assertSame([$dairy->id], $category->sectors()->pluck('sectors.id')->all());

        $this->put(route('admin.categories.update', $category), [
            'name' => ['ar' => 'مدارس وجامعات'],
            'icon' => 'fa-building',
            'active' => '0',
            'sectors' => [$meat->id],
        ])->assertRedirect(route('admin.categories.index'));

        $category->refresh();
        $this->assertSame('مدارس وجامعات', $category->getTranslation('name', 'ar'));
        $this->assertFalse($category->active);
        $this->assertSame([$meat->id], $category->sectors()->pluck('sectors.id')->all());
    }

    public function test_category_names_are_unique_and_icons_come_from_the_list(): void
    {
        $this->signIn();
        SectorCategory::factory()->create(['name' => ['ar' => 'فنادق']]);

        $this->post(route('admin.categories.store'), ['name' => ['ar' => 'فنادق'], 'icon' => 'fa-skull', 'active' => '1'])
            ->assertSessionHasErrors(['name.ar', 'icon']);
    }

    public function test_toggle_switches_the_category_on_and_off(): void
    {
        $this->signIn();
        $category = SectorCategory::factory()->create(['active' => true]);

        $this->patch(route('admin.categories.status', $category))->assertRedirect();
        $this->assertFalse($category->refresh()->active);

        $this->patch(route('admin.categories.status', $category))->assertRedirect();
        $this->assertTrue($category->refresh()->active);
    }

    public function test_a_category_with_clients_cannot_be_deleted(): void
    {
        $this->signIn();
        $used = SectorCategory::factory()->create();
        Client::factory()->create(['sector_category_id' => $used->id]);
        $unused = SectorCategory::factory()->create();

        $this->delete(route('admin.categories.destroy', $used))->assertSessionHas('error');
        $this->assertModelExists($used);

        $this->delete(route('admin.categories.destroy', $unused))->assertRedirect(route('admin.categories.index'));
        $this->assertModelMissing($unused);
    }
}
