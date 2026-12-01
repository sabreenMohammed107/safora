<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\RiskClassRule;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Services\Haccp\StageLimits;
use Database\Seeders\RiskClassRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Reference data: the S×L bands that classify product stage hazards automatically (CCP / OPRP / PRP / none).
 */
class RiskClassRuleTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');
    }

    private function stage(): ProductStage
    {
        $product = Product::factory()->create();

        return $product->stages()->create(['code' => 'P900-S01', 'sequence' => 1, 'name' => ['ar' => 'بسترة']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultBandsPayload(bool $reclassify = false): array
    {
        return [
            'rules' => [
                ['min_score' => '1', 'max_score' => '2', 'plan_class' => 'NONE'],
                ['min_score' => '3', 'max_score' => '7', 'plan_class' => 'PRP'],
                ['min_score' => '8', 'max_score' => '14', 'plan_class' => 'OPRP'],
                ['min_score' => '15', 'max_score' => '25', 'plan_class' => 'CCP'],
            ],
            'reclassify' => $reclassify ? '1' : '0',
        ];
    }

    public function test_the_screen_shows_the_seeded_bands_and_needs_the_haccp_permission(): void
    {
        $this->seed(RiskClassRuleSeeder::class);
        $this->seed(RiskClassRuleSeeder::class);
        $this->assertSame(4, RiskClassRule::query()->count(), 'Re-seeding never duplicates or overwrites bands.');

        $this->signIn();
        $this->get(route('admin.reference.risk-classes.index'))
            ->assertOk()
            ->assertSee(__('reference.risk_classes.title'))
            ->assertSee(__('reference.risk_classes.none'));

        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();
        $this->actingAs($viewer, 'admin');
        $this->get(route('admin.reference.risk-classes.index'))->assertForbidden();
        $this->put(route('admin.reference.risk-classes.update'), $this->defaultBandsPayload())->assertForbidden();
    }

    public function test_bands_are_replaced_as_a_set_and_may_not_overlap(): void
    {
        $this->seed(RiskClassRuleSeeder::class);
        $this->signIn();

        $this->put(route('admin.reference.risk-classes.update'), ['rules' => [
            ['min_score' => '1', 'max_score' => '9', 'plan_class' => 'PRP'],
            ['min_score' => '8', 'max_score' => '25', 'plan_class' => 'CCP'],
        ]])->assertSessionHasErrors('rules');

        $this->put(route('admin.reference.risk-classes.update'), ['rules' => [
            ['min_score' => '10', 'max_score' => '4', 'plan_class' => 'PRP'],
            ['min_score' => '5', 'max_score' => '25', 'plan_class' => 'BAD'],
        ]])->assertSessionHasErrors(['rules.0.max_score', 'rules.1.plan_class']);

        $this->assertSame(4, RiskClassRule::query()->count(), 'Invalid bands leave the saved set alone.');

        $this->put(route('admin.reference.risk-classes.update'), ['rules' => [
            ['min_score' => '12', 'max_score' => '25', 'plan_class' => 'CCP'],
            ['min_score' => '1', 'max_score' => '5', 'plan_class' => 'NONE'],
        ]])->assertRedirect(route('admin.reference.risk-classes.index'))->assertSessionHas('status');

        $bands = RiskClassRule::query()->orderBy('min_score')->get();
        $this->assertSame([[1, 5, null], [12, 25, StageHazardClass::Ccp]], $bands->map(fn (RiskClassRule $rule): array => [$rule->min_score, $rule->max_score, $rule->plan_class])->all());
    }

    public function test_saving_can_reclassify_the_existing_product_hazards(): void
    {
        $stage = $this->stage();
        $high = StageHazard::factory()->for($stage, 'stage')->create(['severity' => 5, 'likelihood' => 3, 'plan_class' => StageHazardClass::Oprp]);
        $low = StageHazard::factory()->for($stage, 'stage')->create(['severity' => 1, 'likelihood' => 2, 'plan_class' => StageHazardClass::Prp]);
        $unrated = StageHazard::factory()->for($stage, 'stage')->create(['severity' => null, 'likelihood' => null, 'plan_class' => StageHazardClass::Oprp]);
        $this->signIn();

        $this->put(route('admin.reference.risk-classes.update'), $this->defaultBandsPayload())->assertRedirect();
        $this->assertSame(StageHazardClass::Oprp, $high->fresh()->plan_class, 'Without the option, existing hazards keep their class.');

        $this->put(route('admin.reference.risk-classes.update'), $this->defaultBandsPayload(reclassify: true))
            ->assertSessionHas('status', __('reference.risk_classes.saved_reclassified', ['count' => 2, 'cards' => 2]));

        $this->assertSame(StageHazardClass::Ccp, $high->fresh()->plan_class);
        $this->assertNull($low->fresh()->plan_class, 'A "None" band clears the class.');
        $this->assertSame(StageHazardClass::Oprp, $unrated->fresh()->plan_class, 'Unrated hazards are left alone.');
    }

    public function test_reclassifying_gives_every_ccp_and_oprp_hazard_without_a_limit_an_empty_card(): void
    {
        $stage = $this->stage();
        $productNumber = sprintf('%03d', (int) substr($stage->product->code, 4));
        $becomesCcp = StageHazard::factory()->for($stage, 'stage')->create(['severity' => 5, 'likelihood' => 3, 'plan_class' => StageHazardClass::Prp]);
        $withLimit = StageHazard::factory()->for($stage, 'stage')->create(['severity' => 5, 'likelihood' => 4, 'plan_class' => StageHazardClass::Ccp]);
        StageCriticalLimit::factory()->for($withLimit, 'stageHazard')->create(['card' => '900-LC-0041', 'code' => '900-LC-0041-1']);
        $becomesPrp = StageHazard::factory()->for($stage, 'stage')->create(['severity' => 1, 'likelihood' => 3, 'plan_class' => StageHazardClass::Oprp]);
        $this->signIn();

        $this->put(route('admin.reference.risk-classes.update'), $this->defaultBandsPayload(reclassify: true))->assertRedirect();

        $card = $becomesCcp->criticalLimits()->sole();
        $this->assertSame([$productNumber.'-LC-0042', $productNumber.'-LC-0042-0', 0, false, StageHazardClass::Ccp, StageLimits::EMPTY_CARD_STATUS], [
            $card->card, $card->code, $card->option_no, $card->is_default, $card->control_class, $card->getTranslation('status', 'ar'),
        ]);
        $this->assertFalse($card->hasValue());
        $this->assertSame(1, $withLimit->criticalLimits()->count(), 'A hazard with a limit gets no extra card.');
        $this->assertSame(0, $becomesPrp->fresh()->criticalLimits()->count(), 'PRP hazards need no card.');
        $this->assertSame(0, StageHazard::query()->whereIn('plan_class', ['CCP', 'OPRP'])->doesntHave('criticalLimits')->count());

        // Saving again adds nothing.
        $this->put(route('admin.reference.risk-classes.update'), $this->defaultBandsPayload(reclassify: true))
            ->assertSessionHas('status', __('reference.risk_classes.saved_reclassified', ['count' => 0, 'cards' => 0]));
    }

    public function test_the_plan_dialog_and_stage_editor_classify_from_s_times_l(): void
    {
        $this->seed(RiskClassRuleSeeder::class);
        $stage = $this->stage();
        $product = $stage->product;
        $stageHazard = StageHazard::factory()->for($stage, 'stage')->create(['severity' => 2, 'likelihood' => 2, 'plan_class' => StageHazardClass::Prp]);
        $this->signIn();

        $this->get(route('admin.reference.products.show', $product))->assertOk()->assertSee(__('reference.risk_classes.auto_hint'));

        $this->put(route('admin.reference.products.plan-rows.update', [$product, $stageHazard]), ['severity' => '5', 'likelihood' => '3', 'plan_class' => 'PRP'])->assertRedirect();
        $this->assertSame(StageHazardClass::Ccp, $stageHazard->fresh()->plan_class, 'The band overrides the posted class.');

        $this->put(route('admin.reference.products.plan-rows.update', [$product, $stageHazard]), ['severity' => '2', 'likelihood' => '4'])->assertRedirect();
        $this->assertSame(StageHazardClass::Oprp, $stageHazard->fresh()->plan_class);

        $this->put(route('admin.reference.products.plan-rows.update', [$product, $stageHazard]), ['severity' => '1', 'likelihood' => '1', 'plan_class' => 'CCP'])->assertRedirect();
        $this->assertNull($stageHazard->fresh()->plan_class);

        $this->put(route('admin.reference.products.plan-rows.update', [$product, $stageHazard]), ['severity' => '', 'likelihood' => '', 'plan_class' => 'OPRP'])->assertRedirect();
        $this->assertSame(StageHazardClass::Oprp, $stageHazard->fresh()->plan_class, 'Unrated: the class is chosen by hand.');

        RiskClassRule::query()->where('min_score', 15)->delete();
        $this->put(route('admin.reference.products.plan-rows.update', [$product, $stageHazard]), ['severity' => '5', 'likelihood' => '4', 'plan_class' => 'PRP'])->assertRedirect();
        $this->assertSame(StageHazardClass::Prp, $stageHazard->fresh()->plan_class, 'A score no band covers keeps the class chosen by hand.');

        $this->post(route('admin.reference.products.stages.hazards.store', [$product, $stage]), [
            'general_hazard_id' => StageHazard::factory()->make()->general_hazard_id,
            'severity' => '3', 'likelihood' => '3', 'plan_class' => 'CCP',
        ])->assertRedirect();
        $this->assertSame(StageHazardClass::Oprp, $stage->hazards()->latest('id')->firstOrFail()->plan_class);
    }
}
