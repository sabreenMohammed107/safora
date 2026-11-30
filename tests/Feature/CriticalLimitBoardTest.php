<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Services\Haccp\LimitDisplay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Critical limits & temperatures (9_CriticalLimits.html): the stage limits of every product plan, by sector
 * and product, with filters, and add / edit / delete writing into the product's plan.
 */
class CriticalLimitBoardTest extends TestCase
{
    use RefreshDatabase;

    private Sector $dairy;

    private StageHazard $pasteurise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->dairy = Sector::factory()->create(['key' => 'SEC-02', 'name' => ['ar' => 'الألبان']]);
        $milk = Product::factory()->create(['code' => 'PRD-0011', 'sector_id' => $this->dairy->id, 'name' => ['ar' => 'حليب مبستر']]);
        $stage = ProductStage::factory()->create(['product_id' => $milk->id, 'code' => 'P011-S03', 'sequence' => 3, 'name' => ['ar' => 'البسترة']]);
        $this->pasteurise = StageHazard::factory()->create(['stage_id' => $stage->id, 'plan_class' => StageHazardClass::Ccp]);
        StageCriticalLimit::factory()->create(['stage_hazard_id' => $this->pasteurise->id, 'card' => '011-LC-0045', 'code' => '011-LC-0045-1', 'option_label' => ['ar' => 'البسترة HTST']]);

        $cooling = ProductStage::factory()->create(['product_id' => $milk->id, 'code' => 'P011-S05', 'sequence' => 5, 'name' => ['ar' => 'التخزين المبرد']]);
        $cold = StageHazard::factory()->create(['stage_id' => $cooling->id, 'plan_class' => StageHazardClass::Oprp]);
        StageCriticalLimit::factory()->create([
            'stage_hazard_id' => $cold->id, 'card' => '011-LC-0046', 'code' => '011-LC-0046-1', 'control_class' => StageHazardClass::Oprp,
            'operator' => '<=', 'target_value' => 5, 'value2' => 8, 'time_operator' => null, 'time_value' => null, 'time_unit' => null,
            'option_label' => ['ar' => 'التبريد'],
        ]);

        $water = Product::factory()->create(['code' => 'PRD-0001', 'name' => ['ar' => 'مياه شرب']]);
        $source = ProductStage::factory()->create(['product_id' => $water->id, 'code' => 'P001-S01', 'name' => ['ar' => 'استلام المياه']]);
        $blank = StageHazard::factory()->create(['stage_id' => $source->id]);
        StageCriticalLimit::factory()->create([
            'stage_hazard_id' => $blank->id, 'card' => '001-LC-0234', 'code' => '001-LC-0234-0', 'option_no' => 0, 'operator' => null,
            'target_value' => null, 'unit' => null, 'time_operator' => null, 'time_value' => null, 'option_label' => null,
        ]);
    }

    public function test_board_opens_on_dairy_and_shows_the_product_limits_as_cards(): void
    {
        $this->get(route('admin.haccp.critical-limits.index'))->assertOk()
            ->assertSeeText('حليب مبستر')
            ->assertSeeText('البسترة HTST')
            ->assertSee('011-LC-0045-1')
            ->assertSee('Temp ≥ 72°C')
            ->assertSee('Critical &gt; 8°C', false)
            ->assertDontSeeText('مياه شرب');
    }

    public function test_limits_are_grouped_once_per_stage_with_full_sector_names(): void
    {
        StageCriticalLimit::factory()->create([
            'stage_hazard_id' => $this->pasteurise->id, 'card' => '011-LC-0045', 'code' => '011-LC-0045-2', 'option_no' => 2, 'is_default' => false,
            'option_label' => ['ar' => 'البسترة بالدفعات'],
        ]);
        Sector::factory()->create(['key' => 'SEC-10', 'name' => ['ar' => 'الصلصات والمعلبات والمخللات']]);

        $html = $this->get(route('admin.haccp.critical-limits.index', ['sector' => $this->dairy->id]))->assertOk()
            ->assertSeeInOrder(['P011-S03', __('critical_limits.stage.counts', ['limits' => 2, 'hazards' => 1]), 'البسترة HTST', 'البسترة بالدفعات', 'P011-S05', 'التبريد'])
            ->assertSee(route('admin.reference.products.show', Product::where('code', 'PRD-0011')->sole()).'#row-'.$this->pasteurise->id)
            ->assertSee('الصلصات والمعلبات والمخللات')
            ->getContent();

        $this->assertSame(1, substr_count($html, 'id="limits-P011-S03"'));
        $this->assertSame(1, substr_count($html, 'id="limits-P011-S05"'));
    }

    public function test_show_more_loads_only_the_next_products_as_a_fragment(): void
    {
        $cheese = Product::factory()->create(['code' => 'PRD-0020', 'sector_id' => $this->dairy->id, 'name' => ['ar' => 'جبن أبيض']]);
        $stage = ProductStage::factory()->create(['product_id' => $cheese->id, 'code' => 'P020-S02', 'sequence' => 2, 'name' => ['ar' => 'التجبين']]);
        $hazard = StageHazard::factory()->create(['stage_id' => $stage->id, 'plan_class' => StageHazardClass::Ccp]);
        StageCriticalLimit::factory()->create(['stage_hazard_id' => $hazard->id, 'card' => '020-LC-0100', 'code' => '020-LC-0100-1']);

        $this->get(route('admin.haccp.critical-limits.index', ['sector' => $this->dairy->id, 'limit' => 1]))->assertOk()
            ->assertSee('011-LC-0045-1')->assertDontSee('020-LC-0100-1')
            ->assertSee(__('critical_limits.remaining', ['count' => 1]))
            ->assertSee('loadMoreLimits', false);

        $fragment = $this->get(route('admin.haccp.critical-limits.index', ['sector' => $this->dairy->id, 'offset' => 1, 'limit' => 1, 'partial' => 1]))->assertOk();
        $fragment->assertSee('id="product-PRD-0020"', false)->assertSee('020-LC-0100-1')
            ->assertDontSee('011-LC-0045-1')->assertDontSee('<html', false)->assertDontSee(__('critical_limits.show_more'));
    }

    public function test_a_page_stops_at_the_card_budget_and_cards_load_their_edit_data_on_demand(): void
    {
        // PRD-0011 has 2 limits; PRD-0030 has 59, so together they pass the 60-card budget.
        $big = Product::factory()->create(['code' => 'PRD-0030', 'sector_id' => $this->dairy->id, 'name' => ['ar' => 'لبن رائب']]);
        $stage = ProductStage::factory()->create(['product_id' => $big->id, 'code' => 'P030-S01', 'sequence' => 1]);
        $hazard = StageHazard::factory()->create(['stage_id' => $stage->id, 'plan_class' => StageHazardClass::Ccp]);
        foreach (range(1, 59) as $option) {
            StageCriticalLimit::factory()->create(['stage_hazard_id' => $hazard->id, 'card' => '030-LC-0001', 'code' => '030-LC-0001-'.$option, 'option_no' => $option]);
        }

        $page = $this->get(route('admin.haccp.critical-limits.index', ['sector' => $this->dairy->id]))->assertOk()
            ->assertSee('id="product-PRD-0011"', false)->assertDontSee('id="product-PRD-0030"', false)
            ->assertSee(__('critical_limits.remaining', ['count' => 1]))
            ->assertSee('openEditFrom(', false);
        $this->assertStringNotContainsString('"keep"', $page->getContent(), 'Cards no longer carry the edit payload.');

        // A product larger than the budget still comes alone.
        $this->get(route('admin.haccp.critical-limits.index', ['sector' => $this->dairy->id, 'offset' => 1, 'partial' => 1]))->assertOk()
            ->assertSee('id="product-PRD-0030"', false)->assertSee('030-LC-0001-59');

        $limit = StageCriticalLimit::query()->where('code', '011-LC-0045-1')->sole();
        $this->getJson(route('admin.haccp.critical-limits.show', $limit))->assertOk()
            ->assertJson([
                'code' => '011-LC-0045-1', 'label' => 'البسترة HTST', 'productLabel' => 'PRD-0011 · حليب مبستر',
                'action' => route('admin.haccp.critical-limits.update', $limit), 'delete' => route('admin.haccp.critical-limits.destroy', $limit),
            ])
            ->assertJsonStructure(['keep' => ['parameter[ar]', 'option_label[en]', 'deviation_rule']]);
    }

    public function test_filters_narrow_by_class_temperature_search_and_blank_stages(): void
    {
        $url = fn (array $query): string => route('admin.haccp.critical-limits.index', ['sector' => $this->dairy->id, ...$query]);

        $this->get($url(['class' => 'OPRP']))->assertOk()->assertSee('011-LC-0046-1')->assertDontSee('011-LC-0045-1');
        $this->get($url(['q' => 'HTST']))->assertOk()->assertSee('011-LC-0045-1')->assertDontSee('011-LC-0046-1');

        $this->get(route('admin.haccp.critical-limits.index', ['sector' => 'all']))->assertOk()->assertDontSee('001-LC-0234-0');
        $this->get(route('admin.haccp.critical-limits.index', ['sector' => 'all', 'blank' => 1]))->assertOk()->assertSee('001-LC-0234-0');
    }

    public function test_adding_a_limit_writes_it_to_the_plan_and_replaces_an_empty_option(): void
    {
        $blank = StageCriticalLimit::query()->where('code', '001-LC-0234-0')->firstOrFail();

        $this->from(route('admin.haccp.critical-limits.index'))->post(route('admin.haccp.critical-limits.store'), [
            'stage_hazard_id' => $blank->stage_hazard_id,
            'operator' => '<=',
            'target_value' => '0.5',
            'unit' => 'mg/kg',
            'limit_text' => ['ar' => '≤ 0.5 mg/kg.'],
            'is_default' => '0',
        ])->assertRedirect(route('admin.haccp.critical-limits.index'))->assertSessionHas('status');

        $this->assertModelMissing($blank);
        $added = StageCriticalLimit::query()->where('stage_hazard_id', $blank->stage_hazard_id)->sole();
        $this->assertSame('001-LC-0234-1', $added->code);
        $this->assertTrue($added->is_default, 'The only option on a card is its default.');
    }

    public function test_editing_keeps_the_short_tolerance_and_untouched_fields(): void
    {
        $limit = StageCriticalLimit::query()->where('code', '011-LC-0046-1')->firstOrFail();
        $limit->update(['parameter' => ['ar' => 'حرارة المنتج'], 'ref_code' => 'CL-0007']);

        $this->put(route('admin.haccp.critical-limits.update', $limit), [
            'operator' => '<=', 'target_value' => '4', 'value2' => '7', 'unit' => '°C', 'control_class' => 'OPRP',
            'parameter' => ['ar' => 'حرارة المنتج'], 'ref_code' => 'CL-0007', 'is_default' => '1',
        ])->assertRedirect();

        $limit->refresh();
        $this->assertSame(4.0, $limit->target_value);
        $this->assertSame(7.0, $limit->value2);
        $this->assertSame('CL-0007', $limit->ref_code);
        $this->assertSame('حرارة المنتج', $limit->getTranslation('parameter', 'ar'));

        $this->put(route('admin.haccp.critical-limits.update', $limit), ['operator' => '<=', 'target_value' => '4', 'value2' => '3', 'unit' => '°C'])
            ->assertSessionHasErrors('value2');
    }

    public function test_deleting_the_default_option_makes_the_next_one_default(): void
    {
        $first = StageCriticalLimit::query()->where('code', '011-LC-0045-1')->firstOrFail();
        $second = StageCriticalLimit::factory()->create(['stage_hazard_id' => $first->stage_hazard_id, 'card' => $first->card, 'code' => $first->card.'-2', 'option_no' => 2, 'is_default' => false]);

        $this->delete(route('admin.haccp.critical-limits.destroy', $first))->assertRedirect();

        $this->assertModelMissing($first);
        $this->assertTrue($second->refresh()->is_default);
    }

    public function test_options_list_products_of_a_sector_and_stage_hazards_of_a_product(): void
    {
        $this->getJson(route('admin.haccp.critical-limits.options', ['sector' => $this->dairy->id]))->assertOk()
            ->assertJsonPath('products.0.code', 'PRD-0011');

        $this->getJson(route('admin.haccp.critical-limits.options', ['product' => 'PRD-0011']))->assertOk()
            ->assertJsonPath('stages.0.code', 'P011-S03')
            ->assertJsonPath('stages.0.hazards.0.id', $this->pasteurise->id)
            ->assertJsonPath('stages.0.hazards.0.class', 'CCP');
    }

    public function test_board_needs_the_haccp_permission(): void
    {
        $role = AdminRole::factory()->granting([AdminPermission::ClientsView->value])->create();
        $this->actingAs(Admin::factory()->withRole($role)->create(), 'admin');

        $this->get(route('admin.haccp.critical-limits.index'))->assertForbidden();
        $this->post(route('admin.haccp.critical-limits.store'), [])->assertForbidden();
    }

    public function test_limit_display_reads_ranges_profiles_and_fahrenheit(): void
    {
        $range = new LimitDisplay(new StageCriticalLimit(['operator' => 'range', 'target_value' => 2, 'value2' => 8, 'unit' => '°C']));
        $this->assertSame('Temp 2°C – 8°C', $range->describe()['standard']);
        $this->assertSame('Temp 35.6°F – 46.4°F', $range->describe('F')['standard']);

        $profile = new LimitDisplay(new StageCriticalLimit(['operator' => 'range', 'target_value' => 5, 'value2' => 60, 'unit' => '°C', 'time_operator' => '<=', 'time_value' => 6, 'time_unit' => 'h']));
        $this->assertSame('60°C → 5°C', $profile->describe()['standard']);
        $this->assertNotNull($profile->gauge());
    }
}
