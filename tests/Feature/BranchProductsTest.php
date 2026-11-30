<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\SectorSource;
use App\Models\Admin;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRequest;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Sector;
use App\Models\Subscription;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Products per branch and product requests (Sprint 8): choosing within allowed sectors only, one
 * branch at a time, the owner's read-only union, and the request → approve / reject workflow that adds
 * the product to the requesting branch.
 */
class BranchProductsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branchA;

    private ClientBranch $branchB;

    private ClientUser $owner;

    private ClientUser $branchUser;

    private ClientUser $branchManager;

    private Sector $dairy;

    private Sector $bakery;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->client = Client::factory()->active()->create();
        $this->branchA = ClientBranch::factory()->for($this->client)->create(['name' => 'Riyadh']);
        $this->branchB = ClientBranch::factory()->for($this->client)->create(['name' => 'Jeddah']);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $roles = ClientRole::createDefaultsFor($this->client);
        $this->branchUser = ClientUser::factory()->forBranch($this->branchA, $roles['branch_user'])->create();
        $this->branchManager = ClientUser::factory()->forBranch($this->branchA, $roles['branch_manager'])->create();

        $this->dairy = Sector::factory()->create(['key' => 'Dairy', 'name' => ['ar' => 'ألبان', 'en' => 'Dairy']]);
        $this->bakery = Sector::factory()->create(['key' => 'Bakery/Pasta', 'name' => ['ar' => 'مخبوزات', 'en' => 'Bakery']]);
        $this->client->extraSectors()->attach($this->dairy, ['source' => SectorSource::Granted]);
    }

    private function asOwnerIn(ClientBranch|string $branch): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $branch instanceof ClientBranch ? $branch->id : $branch]);
    }

    public function test_branch_products_are_chosen_per_sector_within_allowed_sectors(): void
    {
        // Fixed names: random ones can contain each other ("منتج dolor" / "منتج doloremque").
        [$milk, $cheese] = Product::factory()->count(2)->for($this->dairy)
            ->sequence(['name' => ['ar' => 'حليب طازج']], ['name' => ['ar' => 'جبنة بيضاء']])->create();
        $bread = Product::factory()->for($this->bakery)->create(['name' => ['ar' => 'خبز عربي']]);

        $this->asOwnerIn($this->branchA)->get(route('portal.products.index'))
            ->assertOk()->assertSee($milk->name)->assertDontSee($bread->name);

        $this->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$milk->id]])
            ->assertRedirect(route('portal.products.index', ['sector' => 'Dairy']));
        $this->assertEqualsCanonicalizing([$milk->id], $this->branchA->products()->pluck('products.id')->all());
        $this->assertSame(0, $this->branchB->products()->count());

        // Replacing one sector's selection keeps the branch's other products.
        $this->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$cheese->id]]);
        $this->assertEqualsCanonicalizing([$cheese->id], $this->branchA->products()->pluck('products.id')->all());

        // A product outside the allowed sectors, or a sector the client is not allowed, is refused.
        $this->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$bread->id]])->assertSessionHasErrors('products.0');
        $this->put(route('portal.products.update'), ['sector' => 'Bakery/Pasta', 'products' => [$bread->id]])->assertNotFound();
    }

    public function test_all_branches_view_is_a_read_only_union(): void
    {
        $milk = Product::factory()->for($this->dairy)->create();
        $this->branchB->products()->attach($milk);

        $this->asOwnerIn(PortalSession::ALL_BRANCHES)->get(route('portal.products.index'))
            ->assertOk()->assertSee($milk->name)->assertSee('Jeddah')->assertDontSee('name="products[]"', false);

        $this->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$milk->id]])
            ->assertRedirect(route('portal.prp.index'));
        $this->assertSame(0, $this->branchA->products()->count());
    }

    public function test_choosing_products_needs_products_manage(): void
    {
        $milk = Product::factory()->for($this->dairy)->create();

        $this->actingAs($this->branchUser, 'client')->get(route('portal.products.index'))->assertOk()->assertSee($milk->name);
        $this->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$milk->id]])->assertForbidden();

        $this->actingAs($this->branchManager, 'client')->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$milk->id]])->assertRedirect();
        $this->assertTrue($this->branchA->products()->whereKey($milk->id)->exists());
    }

    public function test_private_products_of_another_client_stay_hidden(): void
    {
        $other = Product::factory()->for($this->dairy)->create(['client_id' => Client::factory()->create()->id]);

        $this->asOwnerIn($this->branchA)->get(route('portal.products.index'))->assertDontSee($other->name);
        $this->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$other->id]])->assertSessionHasErrors('products.0');
    }

    public function test_a_branch_requests_a_product_and_an_admin_approves_it_into_that_branch(): void
    {
        $this->actingAs($this->branchUser, 'client')->post(route('portal.product-requests.store'), [
            'name' => 'لبنة بالزعتر', 'sector_id' => $this->dairy->id, 'description' => 'لبنة مصفاة', 'reason' => 'منتج جديد في الفرع',
        ])->assertRedirect(route('portal.product-requests.index'));

        $request = ClientRequest::sole();
        $this->assertSame($this->branchA->id, $request->branch_id);
        $this->assertSame(RequestStatus::Pending, $request->status);

        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->get(route('admin.requests.index'))->assertOk()->assertSee('لبنة بالزعتر');
        $this->post(route('admin.requests.approve', $request), [
            'name_ar' => 'لبنة بالزعتر', 'name_en' => 'Labneh with thyme', 'sector_id' => $this->bakery->id, 'scope' => 'private',
        ])->assertRedirect();

        $request->refresh();
        $product = $request->product;
        $this->assertSame(RequestStatus::Approved, $request->status);
        $this->assertSame('CPR-0001', $product->code);
        $this->assertSame($this->client->id, $product->client_id);
        $this->assertTrue($this->branchA->products()->whereKey($product->id)->exists());
        $this->assertFalse($this->branchB->products()->whereKey($product->id)->exists());
        // The sector it was moved to is granted, so the product is usable.
        $this->assertTrue($this->client->allowedSectors()->whereKey($this->bakery->id)->exists());

        // Deciding twice is refused.
        $this->post(route('admin.requests.reject', $request), ['note' => 'late'])->assertSessionHasErrors('request');
    }

    public function test_requests_are_validated_and_rejection_needs_a_reason(): void
    {
        $milk = Product::factory()->for($this->dairy)->create(['name' => ['ar' => 'حليب', 'en' => 'Milk']]);
        $this->actingAs($this->branchUser, 'client');

        $valid = ['sector_id' => $this->dairy->id, 'description' => 'x', 'reason' => 'y'];
        $this->post(route('portal.product-requests.store'), [...$valid, 'name' => 'milk'])->assertSessionHasErrors(['name' => __('requests.validation.in_catalog')]);
        $this->post(route('portal.product-requests.store'), [...$valid, 'name' => 'زبادي', 'sector_id' => $this->bakery->id])->assertSessionHasErrors('sector_id');
        $this->post(route('portal.product-requests.store'), [...$valid, 'name' => 'زبادي'])->assertRedirect();
        $this->post(route('portal.product-requests.store'), [...$valid, 'name' => 'زبادي'])->assertSessionHasErrors(['name' => __('requests.validation.pending')]);

        $request = ClientRequest::sole();
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin')->post(route('admin.requests.reject', $request), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.requests.reject', $request), ['note' => 'موجود باسم آخر'])->assertRedirect();
        $this->assertSame(RequestStatus::Rejected, $request->refresh()->status);
        $this->assertSame(1, Product::count());
        $this->assertNotNull($milk);

        $this->actingAs($this->branchUser, 'client')->get(route('portal.product-requests.index'))->assertSee('موجود باسم آخر');
    }

    public function test_members_see_only_their_branch_requests_and_admins_need_the_permission(): void
    {
        ClientRequest::create([
            'client_id' => $this->client->id, 'branch_id' => $this->branchB->id, 'type' => ClientRequest::TYPE_PRODUCT,
            'payload' => ['name' => 'طلب جدة', 'sector_id' => $this->dairy->id, 'description' => 'x', 'reason' => 'y'],
        ]);

        $this->actingAs($this->branchUser, 'client')->get(route('portal.product-requests.index'))->assertOk()->assertDontSee('طلب جدة');
        $this->asOwnerIn(PortalSession::ALL_BRANCHES)->get(route('portal.product-requests.index'))->assertSee('طلب جدة');

        $staff = Admin::factory()->withRole()->create();
        $this->actingAs($staff, 'admin')->get(route('admin.requests.index'))->assertForbidden();
    }

    public function test_product_can_be_removed_from_the_open_branch_only(): void
    {
        $milk = Product::factory()->for($this->dairy)->create();
        $this->branchA->products()->attach($milk);
        $this->branchB->products()->attach($milk);

        $this->asOwnerIn($this->branchA)->get(route('portal.products.index'))
            ->assertOk()
            ->assertSee(route('portal.products.destroy', $milk->code))
            ->assertSee(__('products.source.granted'));

        $this->delete(route('portal.products.destroy', $milk->code))->assertRedirect();

        $this->assertFalse($this->branchA->products()->whereKey($milk->id)->exists());
        $this->assertTrue($this->branchB->products()->whereKey($milk->id)->exists());

        $this->actingAs($this->branchUser, 'client')->delete(route('portal.products.destroy', $milk->code))->assertForbidden();
    }

    public function test_owner_adds_a_sector_without_a_request_and_can_remove_it(): void
    {
        $bread = Product::factory()->for($this->bakery)->create();

        $this->asOwnerIn($this->branchA)->get(route('portal.products.index'))
            ->assertOk()->assertSee(__('products.add_sector'))->assertSee('مخبوزات');

        $this->post(route('portal.sectors.store'), ['sectors' => ['Bakery/Pasta']])
            ->assertRedirect(route('portal.products.index', ['sector' => 'Bakery/Pasta']));

        $this->assertTrue($this->client->allowedSectors()->whereKey($this->bakery->id)->exists());
        $this->assertDatabaseHas('client_sectors', ['client_id' => $this->client->id, 'sector_id' => $this->bakery->id, 'source' => SectorSource::Added->value]);
        $this->assertSame('sectors_added', $this->client->activityLogs()->latest('id')->first()->event);

        // Its products can be chosen right away.
        $this->put(route('portal.products.update'), ['sector' => 'Bakery/Pasta', 'products' => [$bread->id]])->assertRedirect();
        $this->assertTrue($this->branchA->products()->whereKey($bread->id)->exists());

        // Already allowed sectors cannot be added again.
        $this->post(route('portal.sectors.store'), ['sectors' => ['Dairy']])->assertSessionHasErrors('sectors.0');

        // Removing the added sector takes its products out of the branches.
        $this->asOwnerIn($this->branchA)->get(route('portal.products.index', ['sector' => 'Bakery/Pasta']))->assertSee(__('products.remove_sector'));
        $this->delete(route('portal.sectors.destroy'), ['sector' => 'Bakery/Pasta'])->assertRedirect(route('portal.products.index'));
        $this->assertFalse($this->client->allowedSectors()->whereKey($this->bakery->id)->exists());
        $this->assertFalse($this->branchA->products()->whereKey($bread->id)->exists());

        // A sector granted by SAFORA cannot be removed from the portal.
        $this->delete(route('portal.sectors.destroy'), ['sector' => 'Dairy'])->assertNotFound();
        $this->assertTrue($this->client->allowedSectors()->whereKey($this->dairy->id)->exists());
    }

    public function test_only_owners_add_or_remove_sectors(): void
    {
        Product::factory()->for($this->bakery)->create();

        $this->actingAs($this->branchManager, 'client')->get(route('portal.products.index'))->assertOk()->assertDontSee(__('products.add_sector'));
        $this->actingAs($this->branchManager, 'client')->post(route('portal.sectors.store'), ['sectors' => ['Bakery/Pasta']])->assertForbidden();
        $this->actingAs($this->branchUser, 'client')->post(route('portal.sectors.store'), ['sectors' => ['Bakery/Pasta']])->assertForbidden();

        $this->assertFalse($this->client->allowedSectors()->whereKey($this->bakery->id)->exists());
    }

    public function test_all_my_sectors_is_the_default_tab_and_saves_across_sectors(): void
    {
        $juices = Sector::factory()->create(['key' => 'Juices', 'name' => ['ar' => 'عصائر', 'en' => 'Juices']]);
        $this->client->extraSectors()->attach($juices, ['source' => SectorSource::Added]);
        $milk = Product::factory()->for($this->dairy)->create(['name' => ['ar' => 'حليب طازج']]);
        $juice = Product::factory()->for($juices)->create(['name' => ['ar' => 'عصير برتقال']]);
        $bread = Product::factory()->for($this->bakery)->create(['name' => ['ar' => 'خبز عربي']]);
        $this->branchA->products()->attach($milk);

        $this->asOwnerIn($this->branchA)->get(route('portal.products.index'))
            ->assertOk()
            ->assertSeeInOrder([__('products.all_sectors'), '1/2', 'ألبان', 'عصائر'])
            ->assertSee($milk->name)->assertSee($juice->name)->assertDontSee($bread->name)
            ->assertSee(__('products.search_all'))
            ->assertSee('name="sector" value="all"', false);

        // One save covers every allowed sector.
        $this->put(route('portal.products.update'), ['sector' => 'all', 'products' => [$juice->id]])
            ->assertRedirect(route('portal.products.index'));
        $this->assertEqualsCanonicalizing([$juice->id], $this->branchA->products()->pluck('products.id')->all());

        // Products outside the allowed sectors are still refused.
        $this->put(route('portal.products.update'), ['sector' => 'all', 'products' => [$juice->id, $bread->id]])->assertSessionHasErrors('products.1');

        // A single sector tab still works and keeps the other sectors' products.
        $this->asOwnerIn($this->branchA)->get(route('portal.products.index', ['sector' => 'Dairy']))->assertOk()->assertDontSee($juice->name);
        $this->put(route('portal.products.update'), ['sector' => 'Dairy', 'products' => [$milk->id]]);
        $this->assertEqualsCanonicalizing([$milk->id, $juice->id], $this->branchA->products()->pluck('products.id')->all());
    }

    public function test_catalog_search_covers_sectors_not_added_and_never_other_clients_private_products(): void
    {
        $cheese = Product::factory()->for($this->dairy)->create(['name' => ['ar' => 'جبنة شيدر', 'en' => 'Cheddar cheese']]);
        $bread = Product::factory()->for($this->bakery)->create(['name' => ['ar' => 'خبز عربي', 'en' => 'Arabic bread']]);
        $chosen = Product::factory()->for($this->dairy)->create(['name' => ['ar' => 'جبنة موزاريلا', 'en' => 'Mozzarella']]);
        $this->branchA->products()->attach($chosen);
        $otherClient = Client::factory()->create();
        Product::factory()->for($this->bakery)->create(['name' => ['ar' => 'خبز سري', 'en' => 'Secret bread'], 'client_id' => $otherClient->id]);
        $own = Product::factory()->for($this->dairy)->create(['name' => ['ar' => 'جبنة خاصة'], 'client_id' => $this->client->id]);
        // A sector whose only product belongs to another client is not offered at all.
        $hidden = Sector::factory()->create(['key' => 'Hidden', 'name' => ['ar' => 'قطاع مخفي', 'en' => 'Hidden']]);
        Product::factory()->for($hidden)->create(['name' => ['ar' => 'خبز مخفي'], 'client_id' => $otherClient->id]);

        $this->asOwnerIn($this->branchA);

        // «الخبز» finds «خبز» (leading «ال» and the hamza/ة folding of the live search), in a sector not added yet.
        $results = $this->getJson(route('portal.products.catalog', ['q' => 'الخبز']))->assertOk()->json('results');
        $this->assertSame([$bread->code], array_column($results, 'code'));
        $this->assertSame(['status' => 'addable', 'sector' => 'Bakery/Pasta'], ['status' => $results[0]['status'], 'sector' => $results[0]['sector']['key']]);

        $results = collect($this->getJson(route('portal.products.catalog', ['q' => 'جبنه']))->json('results'))->keyBy('code');
        $this->assertEqualsCanonicalizing([$cheese->code, $chosen->code, $own->code], $results->keys()->all());
        $this->assertSame('allowed', $results[$cheese->code]['status']);
        $this->assertSame('in_branch', $results[$chosen->code]['status']);

        // Light stemming: «الجبنة» also finds «جبن …».
        $plain = Product::factory()->for($this->bakery)->create(['name' => ['ar' => 'فطيرة جبن', 'en' => 'Cheese pie']]);
        $this->assertContains($plain->code, array_column($this->getJson(route('portal.products.catalog', ['q' => 'الجبنة', 'limit' => 20]))->json('results'), 'code'));

        // English names match too; the best match comes first.
        $this->assertSame($cheese->code, $this->getJson(route('portal.products.catalog', ['q' => 'cheddar cheese']))->json('results.0.code'));

        $this->getJson(route('portal.products.catalog', ['q' => 'سري']))->assertOk()->assertExactJson(['results' => []]);
        $this->getJson(route('portal.products.catalog', ['q' => 'مخفي']))->assertOk()->assertExactJson(['results' => []]);
        $this->getJson(route('portal.products.catalog'))->assertUnprocessable();

        $this->get(route('portal.products.index'))->assertOk()->assertSee('مخبوزات')->assertDontSee('قطاع مخفي')
            ->assertSee(__('products.search_sectors'));
    }

    public function test_a_catalog_product_is_taken_into_the_branch_adding_its_sector_for_owners(): void
    {
        $bread = Product::factory()->for($this->bakery)->create(['name' => ['ar' => 'خبز عربي']]);
        $milk = Product::factory()->for($this->dairy)->create();
        $private = Product::factory()->for($this->bakery)->create(['client_id' => Client::factory()->create()->id]);

        // The request form offers the catalogue check.
        $this->asOwnerIn($this->branchA)->get(route('portal.product-requests.index'))
            ->assertOk()->assertSee(__('requests.portal.catalog_title'))->assertSee(route('portal.products.adopt'));

        // A branch manager may choose a product of an allowed sector, but not add a sector.
        $this->actingAs($this->branchManager, 'client')->post(route('portal.products.adopt'), ['product' => $bread->code])->assertForbidden();
        $this->post(route('portal.products.adopt'), ['product' => $milk->code])
            ->assertRedirect(route('portal.products.index', ['sector' => 'Dairy']))->assertSessionHas('status');
        $this->assertTrue($this->branchA->products()->whereKey($milk->id)->exists());
        $this->actingAs($this->branchUser, 'client')->post(route('portal.products.adopt'), ['product' => $bread->code])->assertForbidden();

        // The owner adds the sector and the product in one step.
        $this->asOwnerIn($this->branchA)->post(route('portal.products.adopt'), ['product' => $bread->code])
            ->assertRedirect(route('portal.products.index', ['sector' => 'Bakery/Pasta']))
            ->assertSessionHas('status', __('products.flash.adopted_with_sector', ['name' => $bread->name, 'sector' => $this->bakery->name, 'branch' => 'Riyadh']));
        $this->assertDatabaseHas('client_sectors', ['client_id' => $this->client->id, 'sector_id' => $this->bakery->id, 'source' => SectorSource::Added->value]);
        $this->assertSame('sectors_added', $this->client->activityLogs()->latest('id')->first()->event);
        $this->assertTrue($this->branchA->products()->whereKey($bread->id)->exists());
        $this->assertFalse($this->branchB->products()->whereKey($bread->id)->exists());

        // Another client's private product can't be taken; all-branches mode is read-only.
        $this->post(route('portal.products.adopt'), ['product' => $private->code])->assertNotFound();
        $this->assertFalse($this->branchA->products()->whereKey($private->id)->exists());
        $this->asOwnerIn(PortalSession::ALL_BRANCHES)->post(route('portal.products.adopt'), ['product' => $milk->code])->assertRedirect(route('portal.prp.index'));
    }
}
