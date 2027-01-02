<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\HaccpProgramGroup;
use App\Models\Sector;
use App\Models\SectorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * HACCP center: PRP groups linked to client sectors (hospitals, restaurants…; many to many), edited as one matrix.
 */
class ProgramGroupSectorTest extends TestCase
{
    use RefreshDatabase;

    private function group(string $key, int $order): HaccpProgramGroup
    {
        return HaccpProgramGroup::create(['key' => $key, 'label' => ['ar' => 'مجموعة '.$key, 'en' => 'Group '.$key], 'icon' => 'fa-broom', 'sort_order' => $order]);
    }

    public function test_the_matrix_lists_groups_and_client_sectors_and_needs_the_haccp_permission(): void
    {
        $this->group('hygiene', 1);
        SectorCategory::factory()->create(['code' => 'CAT-01', 'name' => ['ar' => 'مستشفيات', 'en' => 'Hospitals']]);
        Sector::factory()->create(['key' => 'SEC-01', 'name' => ['ar' => 'المياه والمشروبات', 'en' => 'Water & beverages']]);

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get(route('admin.haccp.program-sectors.index'))
            ->assertOk()
            ->assertSee(__('haccp.program_sectors.title'))
            ->assertSee('مجموعة hygiene')
            ->assertSee('مستشفيات')
            ->assertSee('CAT-01')
            ->assertDontSee('المياه والمشروبات');

        $this->get(route('admin.haccp.programs.index'))->assertSee(route('admin.haccp.program-sectors.index'));

        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();
        $this->actingAs($viewer, 'admin');
        $this->get(route('admin.haccp.program-sectors.index'))->assertForbidden();
        $this->put(route('admin.haccp.program-sectors.update'), ['links' => []])->assertForbidden();
    }

    public function test_saving_syncs_every_group_and_is_audited(): void
    {
        $hygiene = $this->group('hygiene', 1);
        $people = $this->group('people', 2);
        [$hospitals, $hotels, $factories] = SectorCategory::factory()->count(3)->create()->all();
        $people->categories()->attach($factories);

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [
            $hygiene->id => [$hospitals->id, $hotels->id, $hotels->id],
            $people->id => [$hotels->id],
        ]])->assertRedirect(route('admin.haccp.program-sectors.index'))->assertSessionHas('status');

        $this->assertEqualsCanonicalizing([$hospitals->id, $hotels->id], $hygiene->categories()->pluck('sector_categories.id')->all());
        $this->assertSame([$hotels->id], $people->categories()->pluck('sector_categories.id')->all());
        $this->assertEqualsCanonicalizing([$hygiene->id, $people->id], $hotels->programGroups()->pluck('haccp_program_groups.id')->all(), 'One client sector can be in several groups.');

        $entries = AuditLog::query()->where('event', 'program_sectors_updated')->get();
        $this->assertCount(2, $entries);
        $this->assertSame([$factories->code], $entries->firstWhere('subject_id', $people->id)->details['detached']);

        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [$hygiene->id => [$hospitals->id, $hotels->id], $people->id => [$hotels->id]]]);
        $this->assertSame(2, AuditLog::query()->where('event', 'program_sectors_updated')->count(), 'Saving without changes writes nothing.');

        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [$hygiene->id => [$hospitals->id]]]);
        $this->assertSame([], $people->categories()->pluck('sector_categories.id')->all(), 'A group left out of the post loses its client sectors.');
    }

    public function test_unknown_client_sectors_are_rejected(): void
    {
        $hygiene = $this->group('hygiene', 1);

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [$hygiene->id => [999]]])
            ->assertSessionHasErrors('links.'.$hygiene->id.'.0');

        $this->assertSame(0, $hygiene->categories()->count());
    }

    public function test_the_migration_carries_the_food_sector_links_over_to_the_client_sectors(): void
    {
        $hygiene = $this->group('hygiene', 1);
        $people = $this->group('people', 2);
        [$dairy, $meat, $water] = Sector::factory()->count(3)->create()->all();
        [$hospitals, $restaurants] = SectorCategory::factory()->count(2)->create()->all();
        $hospitals->sectors()->attach([$dairy->id, $meat->id]);
        $restaurants->sectors()->attach($meat);

        DB::table('haccp_program_group_sector')->insert([
            ['haccp_program_group_id' => $hygiene->id, 'sector_id' => $dairy->id],
            ['haccp_program_group_id' => $hygiene->id, 'sector_id' => $meat->id],
            ['haccp_program_group_id' => $people->id, 'sector_id' => $dairy->id],
            ['haccp_program_group_id' => $people->id, 'sector_id' => $water->id],
        ]);

        $migration = require database_path('migrations/2027_01_02_120000_create_haccp_program_group_category_table.php');
        $migration->down();
        $migration->up();

        $this->assertEqualsCanonicalizing([$hospitals->id, $restaurants->id], $hygiene->categories()->pluck('sector_categories.id')->all());
        $this->assertSame([$hospitals->id], $people->categories()->pluck('sector_categories.id')->all());
    }
}
