<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\HazardGroup;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Client;
use App\Models\HaccpPlanRef;
use App\Models\Hazard;
use App\Models\HazardAssociation;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Models\Sector;
use App\Models\SectorCategory;
use App\Services\Haccp\HazardAssociationImporter;
use Database\Seeders\HaccpLibrarySeeder;
use Database\Seeders\HazardLibrarySeeder;
use Database\Seeders\SectorCategorySeeder;
use Database\Seeders\SectorSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The relational hazard library: moving the register out of haccp_plan_refs, the standard associations
 * built from critical limits and sector categories, relational integrity, and the admin screens.
 */
class HazardLibraryTest extends TestCase
{
    use RefreshDatabase;

    private function seedLibrary(): void
    {
        $this->seed([SectorSeeder::class, SectorCategorySeeder::class, HaccpLibrarySeeder::class, HazardLibrarySeeder::class]);
    }

    private function hazard(string $code): Hazard
    {
        return Hazard::query()->where('code', $code)->firstOrFail();
    }

    private function stepType(string $code): ProcessStepType
    {
        return ProcessStepType::query()->where('code', $code)->firstOrFail();
    }

    private function sector(string $key): Sector
    {
        return Sector::query()->where('key', $key)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function associationPayload(Sector $sector, array $overrides = []): array
    {
        return [
            'sector_id' => $sector->id, 'product_id' => '', 'step_type_id' => '',
            'default_severity' => '4', 'default_likelihood' => '3',
            'typical_controls' => ['ar' => 'مورد معتمد', 'en' => 'Approved supplier'], 'reference' => 'Codex',
            ...$overrides,
        ];
    }

    public function test_seeder_moves_the_hazard_register_into_the_hazards_table(): void
    {
        $this->seedLibrary();

        $this->assertSame(count(HaccpPlanRef::rows('hazards')), Hazard::count());

        $salmonella = $this->hazard('HZ-B-001');
        $this->assertSame(HazardGroup::Biological, $salmonella->group);
        $this->assertSame('Salmonella spp.', $salmonella->getTranslation('name', 'en'));
        $this->assertSame('السالمونيلا', $salmonella->getTranslation('name', 'ar'));
        $this->assertSame('Pathogen', $salmonella->getTranslation('sub_type', 'en'));
        $this->assertSame(HazardGroup::Halal, $this->hazard('HZ-H-001')->group);
    }

    public function test_seeder_builds_associations_from_critical_limits_at_their_step_type(): void
    {
        $this->seedLibrary();

        $pasteurization = HazardAssociation::query()
            ->whereBelongsTo($this->hazard('HZ-B-001'))
            ->whereBelongsTo($this->sector('SEC-02'))
            ->whereBelongsTo($this->stepType('pasteurization'), 'stepType')
            ->whereNull('product_id')
            ->sole();

        $this->assertSame('≥72°C لمدة ≥15 ثانية.', $pasteurization->getTranslation('typical_controls', 'ar'));
        $this->assertStringContainsString('Codex CXC 57-2004', $pasteurization->reference);
        $this->assertNull($pasteurization->default_severity, 'Risk ratings are not invented by the import.');
    }

    public function test_seeder_adds_the_baseline_only_to_sectors_of_active_categories(): void
    {
        $this->seedLibrary();

        $baseline = fn (Sector $sector): int => HazardAssociation::query()
            ->whereBelongsTo($sector)
            ->whereNull('step_type_id')
            ->whereIn('hazard_id', Hazard::query()->whereIn('code', array_keys(HazardAssociationImporter::BASELINE))->pluck('id'))
            ->count();

        $this->assertSame(count(HazardAssociationImporter::BASELINE), $baseline($this->sector('SEC-02')));
        $this->assertSame(0, $baseline($this->sector('SEC-14')), 'SEC-14 (formerly General Food) is only granted by the inactive retail category.');
    }

    public function test_running_the_seeder_again_keeps_admin_edits_and_deleted_hazards(): void
    {
        $this->seedLibrary();
        $this->hazard('HZ-B-001')->update(['name' => ['ar' => 'سالمونيلا', 'en' => 'Salmonella (edited)']]);
        $this->hazard('HZ-B-002')->delete();
        $association = HazardAssociation::query()->firstOrFail();
        $association->update(['default_severity' => 5, 'default_likelihood' => 2]);
        $counts = [Hazard::withTrashed()->count(), HazardAssociation::count()];

        $this->seed(HazardLibrarySeeder::class);

        $this->assertSame($counts, [Hazard::withTrashed()->count(), HazardAssociation::count()]);
        $this->assertSame('Salmonella (edited)', $this->hazard('HZ-B-001')->getTranslation('name', 'en'));
        $this->assertSoftDeleted('hazards', ['code' => 'HZ-B-002']);
        $this->assertSame(10, $association->fresh()->default_score);
    }

    public function test_command_adds_the_baseline_for_a_newly_granted_sector(): void
    {
        $this->seedLibrary();
        $sector = Sector::factory()->create();
        SectorCategory::query()->where('code', 'CAT-01')->firstOrFail()->sectors()->attach($sector);

        $this->artisan('haccp:hazards:associate')
            ->expectsOutputToContain('Created 0 associations from critical limits and '.count(HazardAssociationImporter::BASELINE).' sector-category baseline associations.')
            ->assertSuccessful();

        $this->assertSame(count(HazardAssociationImporter::BASELINE), $sector->hazardAssociations()->count());
    }

    public function test_command_fails_while_the_hazard_library_is_empty(): void
    {
        $this->artisan('haccp:hazards:associate')->expectsOutputToContain('HazardLibrarySeeder')->assertFailed();
    }

    public function test_association_default_score_follows_its_ratings(): void
    {
        $association = HazardAssociation::factory()->create(['default_severity' => 4, 'default_likelihood' => 3]);
        $this->assertSame(12, $association->default_score);

        $association->update(['default_likelihood' => null]);
        $this->assertNull($association->fresh()->default_score);
    }

    public function test_deleting_a_sector_or_product_removes_its_associations(): void
    {
        $product = Product::factory()->create();
        $productAssociation = HazardAssociation::factory()->forProduct($product)->create();
        $sectorAssociation = HazardAssociation::factory()->create();

        $product->delete();
        $sectorAssociation->sector->delete();

        $this->assertModelMissing($productAssociation);
        $this->assertModelMissing($sectorAssociation);
    }

    public function test_a_step_type_in_use_cannot_be_deleted(): void
    {
        $stepType = ProcessStepType::factory()->create();
        HazardAssociation::factory()->atStep($stepType)->create();

        $this->expectException(QueryException::class);

        $stepType->delete();
    }

    public function test_admin_lists_and_filters_hazards_by_group(): void
    {
        $this->seedLibrary();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->get(route('admin.haccp.hazards.index', ['group' => HazardGroup::Physical->value]))
            ->assertOk()
            ->assertSee('HZ-P-001')
            ->assertDontSee('HZ-B-001');
    }

    public function test_admin_edit_screen_lists_where_the_hazard_is_expected(): void
    {
        $stepType = ProcessStepType::factory()->create(['name' => ['ar' => 'البسترة', 'en' => 'Pasteurization']]);
        $association = HazardAssociation::factory()->atStep($stepType)->create();

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->get(route('admin.haccp.hazards.create'))->assertOk();
        $this->get(route('admin.haccp.hazards.edit', $association->hazard))
            ->assertOk()
            ->assertSee($association->sector->name)
            ->assertSee('البسترة')
            ->assertSee('S×L = 8');
    }

    public function test_admin_creates_a_hazard_with_the_next_code_of_its_group(): void
    {
        $this->seedLibrary();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->post(route('admin.haccp.hazards.store'), [
                'group' => 'biological', 'name' => ['ar' => 'نوروفيروس', 'en' => 'Norovirus'], 'sub_type' => ['ar' => 'فيروس', 'en' => ''],
                'source' => 'Codex CXG 79-2012', 'typical_severity' => '4',
            ])
            ->assertRedirect(route('admin.haccp.hazards.edit', 'HZ-B-014'));

        $hazard = $this->hazard('HZ-B-014');
        $this->assertSame('Norovirus', $hazard->getTranslation('name', 'en'));
        $this->assertSame(['ar' => 'فيروس'], $hazard->getTranslations('sub_type'));
        $this->assertSame(4, $hazard->typical_severity);
    }

    public function test_hazard_validation_rejects_an_unknown_group_missing_name_and_out_of_range_severity(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin')
            ->post(route('admin.haccp.hazards.store'), ['group' => 'spiritual', 'name' => ['ar' => '', 'en' => 'X'], 'typical_severity' => '6'])
            ->assertSessionHasErrors(['group', 'name.ar', 'typical_severity']);

        $this->assertSame(0, Hazard::count());
    }

    public function test_a_hazard_keeps_its_group_when_edited(): void
    {
        $hazard = Hazard::factory()->create(['code' => 'HZ-B-901']);

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->put(route('admin.haccp.hazards.update', $hazard), ['group' => 'physical', 'name' => ['ar' => 'معدل', 'en' => 'Edited']])
            ->assertRedirect(route('admin.haccp.hazards.edit', $hazard));

        $hazard->refresh();
        $this->assertSame(HazardGroup::Biological, $hazard->group);
        $this->assertSame('Edited', $hazard->getTranslation('name', 'en'));
    }

    public function test_deleting_a_hazard_soft_deletes_it(): void
    {
        $hazard = Hazard::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->delete(route('admin.haccp.hazards.destroy', $hazard))
            ->assertRedirect(route('admin.haccp.hazards.index'));

        $this->assertSoftDeleted($hazard);
    }

    public function test_staff_without_haccp_manage_cannot_reach_the_hazard_library(): void
    {
        $hazard = Hazard::factory()->create();
        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();

        $this->actingAs($viewer, 'admin');
        $this->get(route('admin.haccp.hazards.index'))->assertForbidden();
        $this->post(route('admin.haccp.hazards.associations.store', $hazard), $this->associationPayload(Sector::factory()->create()))->assertForbidden();

        $this->assertSame(0, HazardAssociation::count());
    }

    public function test_admin_adds_an_association_for_a_catalog_product_and_step(): void
    {
        $hazard = Hazard::factory()->create();
        $product = Product::factory()->create();
        $stepType = ProcessStepType::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->post(route('admin.haccp.hazards.associations.store', $hazard), $this->associationPayload($product->sector, [
                'product_id' => $product->id, 'step_type_id' => $stepType->id,
            ]))
            ->assertRedirect(route('admin.haccp.hazards.edit', $hazard).'#associations');

        $association = $hazard->associations()->sole();
        $this->assertTrue($association->product->is($product));
        $this->assertTrue($association->stepType->is($stepType));
        $this->assertSame(12, $association->default_score);
    }

    public function test_an_association_product_must_be_a_catalog_product_of_its_sector(): void
    {
        $hazard = Hazard::factory()->create();
        $sector = Sector::factory()->create();
        $otherSectorProduct = Product::factory()->create();
        $privateProduct = Product::factory()->for($sector)->create(['client_id' => Client::factory()->create()->id]);

        $this->actingAs(Admin::factory()->create(), 'admin');

        foreach ([$otherSectorProduct, $privateProduct] as $product) {
            $this->post(route('admin.haccp.hazards.associations.store', $hazard), $this->associationPayload($sector, ['product_id' => $product->id]))
                ->assertSessionHasErrors('product_id');
        }

        $this->assertSame(0, HazardAssociation::count());
    }

    public function test_the_same_hazard_sector_product_and_step_cannot_be_associated_twice(): void
    {
        $association = HazardAssociation::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->post(route('admin.haccp.hazards.associations.store', $association->hazard), $this->associationPayload($association->sector))
            ->assertSessionHasErrors(['sector_id' => __('hazards.validation.duplicate_association')]);

        $this->assertSame(1, HazardAssociation::count());
    }

    public function test_admin_updates_an_association_without_tripping_the_duplicate_check(): void
    {
        $association = HazardAssociation::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->put(route('admin.haccp.hazards.associations.update', [$association->hazard, $association]), $this->associationPayload($association->sector, ['default_severity' => '5', 'default_likelihood' => '4']))
            ->assertSessionHasNoErrors();

        $this->assertSame(20, $association->fresh()->default_score);
    }

    public function test_association_routes_only_open_under_their_own_hazard(): void
    {
        $association = HazardAssociation::factory()->create();
        $otherHazard = Hazard::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->put(route('admin.haccp.hazards.associations.update', [$otherHazard, $association]), $this->associationPayload($association->sector))->assertNotFound();
        $this->delete(route('admin.haccp.hazards.associations.destroy', [$otherHazard, $association]))->assertNotFound();

        $this->assertModelExists($association);
    }

    public function test_admin_removes_an_association(): void
    {
        $association = HazardAssociation::factory()->create();

        $this->actingAs(Admin::factory()->create(), 'admin')
            ->delete(route('admin.haccp.hazards.associations.destroy', [$association->hazard, $association]))
            ->assertRedirect();

        $this->assertModelMissing($association);
    }
}
