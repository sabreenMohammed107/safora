<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Allergen;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\PackagingMaterial;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductDescription;
use App\Models\RawMaterial;
use App\Models\Subscription;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A branch's product descriptions: composition from the company's raw materials (order and share),
 * packaging, allergens derived from the materials, versioning, and branch / company isolation.
 */
class ProductDescriptionTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branch;

    private ClientUser $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branch = ClientBranch::factory()->for($this->client)->create();
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $this->product = Product::factory()->create();
        $this->branch->products()->attach($this->product);
    }

    private function asOwner(?ClientBranch $branch = null): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => ($branch ?? $this->branch)->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'ph' => '4.2', 'water_activity' => '0.950', 'shelf_life' => '21 days', 'storage_conditions' => '0–4 °C',
            'intended_use' => 'Ready to eat', 'target_consumers' => 'General public', 'raw_materials' => [], 'packaging_materials' => [],
            ...$overrides,
        ];
    }

    public function test_owner_describes_a_product_with_its_composition_and_packaging(): void
    {
        $milk = RawMaterial::factory()->for($this->client)->withAllergens(Allergen::Milk)->create();
        $culture = RawMaterial::factory()->for($this->client)->create();
        $sesame = RawMaterial::factory()->for($this->client)->withAllergens(Allergen::Sesame, Allergen::Milk)->create();
        $cup = PackagingMaterial::factory()->for($this->client)->create();

        $this->asOwner()
            ->put(route('portal.product-descriptions.update', $this->product), $this->payload([
                'raw_materials' => [['id' => $sesame->id, 'percentage' => '2'], ['id' => $milk->id, 'percentage' => '97.5'], ['id' => $culture->id, 'percentage' => '']],
                'packaging_materials' => [$cup->id],
            ]))
            ->assertRedirect(route('portal.product-descriptions.edit', $this->product));

        $description = ProductDescription::query()->where('branch_id', $this->branch->id)->whereBelongsTo($this->product)->sole();
        $this->assertSame([1, 4.2, 0.95, $this->client->id, $this->owner->id], [$description->version, $description->ph, $description->water_activity, $description->client_id, $description->updated_by]);
        $this->assertSame([$sesame->id, $milk->id, $culture->id], $description->rawMaterials->pluck('id')->all());
        $this->assertSame([2.0, 97.5, null], $description->rawMaterials->map(fn (RawMaterial $material): ?float => $material->pivot->percentage === null ? null : (float) $material->pivot->percentage)->all());
        $this->assertSame([$cup->id], $description->packagingMaterials->pluck('id')->all());
        $this->assertSame([Allergen::Milk, Allergen::Sesame], $description->allergens()->all());

        $this->get(route('portal.product-descriptions.index'))->assertOk()->assertSee(Allergen::Sesame->label());
        $this->get(route('portal.product-descriptions.edit', $this->product))->assertOk()->assertSee($sesame->name);
    }

    public function test_saving_again_raises_the_version_and_replaces_the_composition(): void
    {
        $first = RawMaterial::factory()->for($this->client)->create();
        $second = RawMaterial::factory()->for($this->client)->create();
        $this->asOwner()->put(route('portal.product-descriptions.update', $this->product), $this->payload(['raw_materials' => [['id' => $first->id]]]));

        $this->put(route('portal.product-descriptions.update', $this->product), $this->payload(['raw_materials' => [['id' => $second->id]]]));

        $description = ProductDescription::query()->sole();
        $this->assertSame(2, $description->version);
        $this->assertSame([$second->id], $description->rawMaterials->pluck('id')->all());
    }

    public function test_shares_above_100_percent_and_out_of_range_values_are_rejected(): void
    {
        [$a, $b] = RawMaterial::factory()->for($this->client)->count(2)->create();

        $this->asOwner()
            ->put(route('portal.product-descriptions.update', $this->product), $this->payload([
                'raw_materials' => [['id' => $a->id, 'percentage' => '60'], ['id' => $b->id, 'percentage' => '50']],
            ]))
            ->assertSessionHasErrors(['raw_materials' => __('materials.validation.over_100', ['total' => '110'])]);

        $this->put(route('portal.product-descriptions.update', $this->product), $this->payload(['ph' => '15', 'water_activity' => '1.2']))
            ->assertSessionHasErrors(['ph', 'water_activity']);

        $this->assertSame(0, ProductDescription::count());
    }

    public function test_materials_of_another_company_or_out_of_use_cannot_be_used(): void
    {
        $foreign = RawMaterial::factory()->create();
        $retired = RawMaterial::factory()->for($this->client)->create(['active' => false]);
        $foreignPack = PackagingMaterial::factory()->create();

        $this->asOwner()
            ->put(route('portal.product-descriptions.update', $this->product), $this->payload([
                'raw_materials' => [['id' => $foreign->id], ['id' => $retired->id]],
                'packaging_materials' => [$foreignPack->id],
            ]))
            ->assertSessionHasErrors(['raw_materials.0.id', 'raw_materials.1.id', 'packaging_materials.0']);

        $this->assertSame(0, ProductDescription::count());
    }

    public function test_a_material_retired_later_can_stay_in_the_description(): void
    {
        $material = RawMaterial::factory()->for($this->client)->create();
        $this->asOwner()->put(route('portal.product-descriptions.update', $this->product), $this->payload(['raw_materials' => [['id' => $material->id]]]));
        $material->delete();

        $this->put(route('portal.product-descriptions.update', $this->product), $this->payload(['raw_materials' => [['id' => $material->id]]]))
            ->assertSessionHasNoErrors();

        $this->assertSame([$material->id], ProductDescription::query()->sole()->rawMaterials->pluck('id')->all());
    }

    public function test_a_product_that_is_not_made_in_the_open_branch_is_not_found(): void
    {
        $elsewhere = Product::factory()->create();

        $this->asOwner();
        $this->get(route('portal.product-descriptions.edit', $elsewhere))->assertNotFound();
        $this->put(route('portal.product-descriptions.update', $elsewhere), $this->payload())->assertNotFound();

        $this->assertSame(0, ProductDescription::count());
    }

    public function test_each_branch_keeps_its_own_description_of_the_same_product(): void
    {
        $otherBranch = ClientBranch::factory()->for($this->client)->create();
        $otherBranch->products()->attach($this->product);
        ProductDescription::factory()->forBranch($otherBranch)->for($this->product)->create(['shelf_life' => '5 days']);

        $this->asOwner()->put(route('portal.product-descriptions.update', $this->product), $this->payload(['shelf_life' => '21 days']));

        $this->assertSame(
            ['5 days', '21 days'],
            [
                ProductDescription::query()->where('branch_id', $otherBranch->id)->value('shelf_life'),
                ProductDescription::query()->where('branch_id', $this->branch->id)->value('shelf_life'),
            ],
        );
    }
}
