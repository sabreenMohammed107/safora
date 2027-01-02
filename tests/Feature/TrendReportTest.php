<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\FormLayout;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Models\HaccpProgramGroup;
use App\Models\HaccpRecord;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Forms\TrendChart;
use App\Services\PortalSession;
use Database\Seeders\HaccpProgramSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The trend chart of `trend_report` forms (Sprint 8): one line per type summed over the areas, in date
 * order, with the change from the previous period — from the open branch's records only.
 */
class TrendReportTest extends TestCase
{
    use RefreshDatabase;

    private HaccpForm $form;

    private ClientBranch $branch;

    private ClientUser $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlanSeeder::class, HaccpProgramSeeder::class]);
        $client = Client::factory()->active()->create();
        HaccpProgramGroup::query()->each(fn (HaccpProgramGroup $group) => $group->categories()->attach($client->sector_category_id));
        $this->branch = ClientBranch::factory()->for($client)->create();
        $this->owner = ClientUser::factory()->for($client)->create();
        Subscription::factory()->for($client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        $this->form = HaccpForm::factory()->create([
            'code' => 'PRP-01-F14',
            'program_id' => HaccpProgram::where('code', 'PRP-01')->value('id'),
            'layout_type' => FormLayout::TrendReport,
            'config' => [
                'periods' => [],
                'areas' => [['ar' => 'الإنتاج', 'en' => 'Production'], ['ar' => 'المخازن', 'en' => 'Stores']],
                'pests' => [['ar' => 'ذباب', 'en' => 'Flies'], ['ar' => 'قوارض', 'en' => 'Rodents']],
            ],
        ]);
    }

    private function record(ClientBranch $branch, string $date, string $label, array $counts): HaccpRecord
    {
        return HaccpRecord::create([
            'client_id' => $branch->client_id, 'branch_id' => $branch->id, 'form_id' => $this->form->id, 'form_code' => $this->form->code,
            'record_date' => $date, 'status' => 'submitted',
            'data' => ['date' => $date, 'period' => 'monthly', 'label' => $label, ...$counts],
        ]);
    }

    public function test_series_sum_each_type_over_the_areas_in_date_order(): void
    {
        $october = $this->record($this->branch, '2026-10-31', 'Oct', ['x1_1' => 4, 'x2_1' => 1, 'x1_2' => 0, 'x2_2' => 2]);
        $september = $this->record($this->branch, '2026-09-30', 'Sep', ['x1_1' => 2, 'x2_1' => 0, 'x1_2' => 3]);

        $chart = app(TrendChart::class)->build($this->form, collect([$september, $october]));

        $this->assertSame(['Sep', 'Oct'], $chart['labels']);
        $this->assertSame([2.0, 5.0], $chart['series'][0]['values']);
        $this->assertSame([3.0, 2.0], $chart['series'][1]['values']);
        $this->assertSame(3.0, $chart['series'][0]['change']);
        $this->assertSame(-1.0, $chart['series'][1]['change']);
        $this->assertSame([9.0, 3.0], array_column($chart['areas'], 'total'));
        $this->assertSame(TrendChart::COLORS[0], $chart['series'][0]['color']);
        // The highest value sits on the top of the plot, zero on the baseline.
        $this->assertSame((float) $chart['top'], $chart['series'][0]['points'][1]['y']);
        $this->assertSame((float) ($chart['height'] - $chart['bottom']), $chart['ticks'][0]['y']);
    }

    public function test_the_workspace_draws_the_open_branch_chart_only(): void
    {
        $other = ClientBranch::factory()->for($this->branch->client)->create();
        $this->record($this->branch, '2026-10-31', 'Oct-26', ['x1_1' => 4]);
        $this->record($other, '2026-10-31', 'OtherBranch', ['x1_1' => 9]);

        $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->get(route('portal.prp.forms.show', $this->form))
            ->assertOk()
            ->assertSee(__('prp.trend.title'))
            ->assertSee('<polyline', false)
            ->assertSee('Oct-26')
            ->assertDontSee('OtherBranch');
    }

    public function test_an_empty_trend_report_shows_a_hint_and_other_layouts_no_chart(): void
    {
        $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $this->branch->id])
            ->get(route('portal.prp.forms.show', $this->form))->assertOk()->assertSee(__('prp.trend.empty'));

        $simple = HaccpForm::factory()->create(['code' => 'PRP-01-F15', 'program_id' => $this->form->program_id]);
        $this->assertNull(app(TrendChart::class)->build($simple, collect()));
    }
}
