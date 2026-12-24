<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\AuditLog;
use App\Models\HaccpProgramGroup;
use App\Models\Sector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * HACCP center: PRP groups linked to client sectors (many to many), edited as one matrix.
 */
class ProgramGroupSectorTest extends TestCase
{
    use RefreshDatabase;

    private function group(string $key, int $order): HaccpProgramGroup
    {
        return HaccpProgramGroup::create(['key' => $key, 'label' => ['ar' => 'مجموعة '.$key, 'en' => 'Group '.$key], 'icon' => 'fa-broom', 'sort_order' => $order]);
    }

    public function test_the_matrix_lists_groups_and_sectors_and_needs_the_haccp_permission(): void
    {
        $this->group('hygiene', 1);
        Sector::factory()->create(['key' => 'SEC-01', 'name' => ['ar' => 'المخابز', 'en' => 'Bakeries']]);

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get(route('admin.haccp.program-sectors.index'))
            ->assertOk()
            ->assertSee(__('haccp.program_sectors.title'))
            ->assertSee('مجموعة hygiene')
            ->assertSee('المخابز');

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
        [$bakeries, $dairy, $meat] = Sector::factory()->count(3)->create()->all();
        $people->sectors()->attach($meat);

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [
            $hygiene->id => [$bakeries->id, $dairy->id, $dairy->id],
            $people->id => [$dairy->id],
        ]])->assertRedirect(route('admin.haccp.program-sectors.index'))->assertSessionHas('status');

        $this->assertEqualsCanonicalizing([$bakeries->id, $dairy->id], $hygiene->sectors()->pluck('sectors.id')->all());
        $this->assertSame([$dairy->id], $people->sectors()->pluck('sectors.id')->all());
        $this->assertEqualsCanonicalizing([$hygiene->id, $people->id], $dairy->programGroups()->pluck('haccp_program_groups.id')->all(), 'One sector can be in several groups.');

        $entries = AuditLog::query()->where('event', 'program_sectors_updated')->get();
        $this->assertCount(2, $entries);
        $this->assertSame([$meat->key], $entries->firstWhere('subject_id', $people->id)->details['detached']);

        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [$hygiene->id => [$bakeries->id, $dairy->id], $people->id => [$dairy->id]]]);
        $this->assertSame(2, AuditLog::query()->where('event', 'program_sectors_updated')->count(), 'Saving without changes writes nothing.');

        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [$hygiene->id => [$bakeries->id]]]);
        $this->assertSame([], $people->sectors()->pluck('sectors.id')->all(), 'A group left out of the post loses its sectors.');
    }

    public function test_unknown_sectors_are_rejected(): void
    {
        $hygiene = $this->group('hygiene', 1);

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->put(route('admin.haccp.program-sectors.update'), ['links' => [$hygiene->id => [999]]])
            ->assertSessionHasErrors('links.'.$hygiene->id.'.0');

        $this->assertSame(0, $hygiene->sectors()->count());
    }
}
