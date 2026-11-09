<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Allergen;
use App\Enums\PackagingType;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\PackagingMaterial;
use App\Models\Plan;
use App\Models\RawMaterial;
use App\Models\Subscription;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The company's raw materials and packaging materials: per-company codes, allergens and material type
 * validation, soft deletion, company isolation and the HACCP-plan permission.
 */
class MaterialsLibraryTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create();
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
    }

    private function asOwner(): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id]);
    }

    public function test_owner_adds_a_raw_material_with_its_allergens(): void
    {
        $this->asOwner()
            ->post(route('portal.raw-materials.store'), [
                'name' => 'Skimmed milk powder', 'supplier' => 'Almarai', 'origin' => 'KSA',
                'allergens' => ['milk', 'soybeans'], 'storage_conditions' => 'Dry, below 25 °C', 'active' => '1',
            ])
            ->assertRedirect(route('portal.raw-materials.index'));

        $material = $this->client->rawMaterials()->sole();
        $this->assertSame('RM-001', $material->code);
        $this->assertEqualsCanonicalizing([Allergen::Milk, Allergen::Soybeans], $material->allergens->all());
        $this->assertTrue($material->active);

        $this->get(route('portal.raw-materials.index'))->assertOk()->assertSee('RM-001')->assertSee(Allergen::Milk->label());
    }

    public function test_codes_are_numbered_per_company_and_never_reused(): void
    {
        RawMaterial::factory()->for(Client::factory()->active())->create(['code' => 'RM-007']);
        RawMaterial::factory()->for($this->client)->create(['code' => 'RM-001'])->delete();

        $this->asOwner()->post(route('portal.raw-materials.store'), ['name' => 'Sugar', 'active' => '1']);

        $this->assertSame(['RM-001', 'RM-002'], $this->client->rawMaterials()->withTrashed()->orderBy('code')->pluck('code')->all());
    }

    public function test_raw_material_needs_a_name_and_known_allergens(): void
    {
        $this->asOwner()
            ->post(route('portal.raw-materials.store'), ['name' => '', 'allergens' => ['milk', 'chocolate']])
            ->assertSessionHasErrors(['name', 'allergens.1']);

        $this->assertSame(0, RawMaterial::count());
    }

    public function test_owner_edits_and_soft_deletes_a_raw_material(): void
    {
        $material = RawMaterial::factory()->for($this->client)->withAllergens(Allergen::Eggs)->create();

        $this->asOwner()
            ->put(route('portal.raw-materials.update', $material), ['name' => 'Whole egg powder', 'allergens' => [], 'active' => '0'])
            ->assertRedirect(route('portal.raw-materials.index'));

        $material->refresh();
        $this->assertSame(['Whole egg powder', false], [$material->name, $material->active]);
        $this->assertTrue($material->allergens->isEmpty());

        $this->delete(route('portal.raw-materials.destroy', $material))->assertRedirect(route('portal.raw-materials.index'));
        $this->assertSoftDeleted($material);
    }

    public function test_owner_adds_a_packaging_material(): void
    {
        $this->asOwner()
            ->post(route('portal.packaging-materials.store'), [
                'name' => 'PET bottle 500 ml', 'material_type' => 'plastic', 'food_contact' => '1', 'closure_system' => 'Screw cap', 'active' => '1',
            ])
            ->assertRedirect(route('portal.packaging-materials.index'));

        $material = $this->client->packagingMaterials()->sole();
        $this->assertSame(['PK-001', PackagingType::Plastic, true], [$material->code, $material->material_type, $material->food_contact]);
    }

    public function test_packaging_needs_a_known_material_type(): void
    {
        $this->asOwner()
            ->post(route('portal.packaging-materials.store'), ['name' => 'Wrap', 'material_type' => 'wood'])
            ->assertSessionHasErrors('material_type');

        $this->assertSame(0, PackagingMaterial::count());
    }

    public function test_another_companys_materials_are_not_found(): void
    {
        $foreignRaw = RawMaterial::factory()->create(['name' => 'Foreign flour']);
        $foreignPack = PackagingMaterial::factory()->create(['name' => 'Foreign can']);

        $this->asOwner();
        $this->get(route('portal.raw-materials.edit', $foreignRaw))->assertNotFound();
        $this->put(route('portal.raw-materials.update', $foreignRaw), ['name' => 'Taken', 'active' => '1'])->assertNotFound();
        $this->delete(route('portal.raw-materials.destroy', $foreignRaw))->assertNotFound();
        $this->put(route('portal.packaging-materials.update', $foreignPack), ['name' => 'Taken', 'material_type' => 'metal'])->assertNotFound();
        $this->delete(route('portal.packaging-materials.destroy', $foreignPack))->assertNotFound();

        $this->assertSame(['Foreign flour', 'Foreign can'], [$foreignRaw->fresh()->name, $foreignPack->fresh()->name]);
        $this->get(route('portal.raw-materials.index'))->assertOk()->assertDontSee('Foreign flour');
    }

    public function test_a_user_without_the_haccp_plans_permission_is_forbidden(): void
    {
        $branchUser = ClientUser::factory()->forBranch($this->branch, ClientRole::createDefaultsFor($this->client)['branch_user'])->create();

        $this->actingAs($branchUser, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id]);
        $this->get(route('portal.raw-materials.index'))->assertForbidden();
        $this->post(route('portal.packaging-materials.store'), ['name' => 'Box', 'material_type' => 'paper'])->assertForbidden();

        $this->assertSame(0, PackagingMaterial::count());
    }
}
