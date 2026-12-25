<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\ControlClass;
use App\Enums\ProgramStatus;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanRef;
use App\Models\HaccpPlanTemplate;
use App\Models\HaccpTraceTemplate;
use App\Models\Product;
use App\Models\Sector;
use App\Services\Haccp\LibrarySchema;
use Database\Seeders\HaccpLibrarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * HACCP libraries (Sprint 6): critical limits, CCP/OPRP points, plan templates with shared sections,
 * and traceability products — seeding, access, validation/whitelisting and the approval gates.
 */
class HaccpLibrariesTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(HaccpLibrarySeeder::class);
        $this->admin = Admin::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function limitPayload(array $overrides = []): array
    {
        return [
            'sector' => 'Dairy', 'control_class' => 'CCP', 'status' => 'active',
            'product' => ['ar' => 'لبن', 'en' => 'Laban'], 'step' => ['ar' => 'التبريد', 'en' => 'Cooling'],
            'parameter' => ['ar' => 'الحرارة', 'en' => 'Temperature'], 'operator' => '<=', 'value_min' => '4', 'unit' => '°C',
            'critical_text' => ['ar' => 'لا يزيد عن 4°C', 'en' => ''],
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pointPayload(array $overrides = []): array
    {
        return [
            'control_class' => 'CCP', 'status' => 'draft', 'step' => ['ar' => 'البسترة'],
            'critical_limit_id' => HaccpCriticalLimit::where('code', 'CL-0001')->value('id'),
            'hazard_code' => 'HZ-B-001', 'severity' => '4', 'likelihood' => '3',
            'decision' => ['significant' => 'yes', 'available' => 'yes', 'designed' => 'no'],
            'monitoring' => ['monitorHow' => ['ar' => 'قياس', 'en' => 'Measure']],
            'flow_confirmed' => '0', 'limit_validated' => '0',
            ...$overrides,
        ];
    }

    public function test_seeder_loads_every_library_idempotently_with_stored_choice_values(): void
    {
        $this->seed(HaccpLibrarySeeder::class);

        $this->assertSame(86, HaccpCriticalLimit::count());
        $this->assertSame(16, HaccpControlPoint::count());
        $this->assertSame(['cake', 'legumes', 'potato', 'poultry'], HaccpPlanTemplate::orderBy('key')->pluck('key')->all());
        $this->assertSame(11, HaccpTraceTemplate::count());
        $this->assertEqualsCanonicalizing(['team', 'method', 'decision', 'prp', 'monitor', 'verify', 'deviation', 'hazards'], HaccpPlanRef::pluck('key')->all());

        $poultry = HaccpPlanTemplate::where('key', 'poultry')->first();
        $this->assertSame('biological', $poultry->hazards[0]['type']);
        $this->assertSame(['ar' => 'استلام المواد', 'en' => 'Material receipt'], $poultry->hazards[0]['step']);

        $this->assertSame('held', HaccpTraceTemplate::first()->sample_records['tr04'][0]['holdStatus']);
        $this->assertNotContains('Dairy ألبان', HaccpCriticalLimit::distinct()->pluck('sector')->all());
        $this->assertSame('60 → 10 °C · 2 h', HaccpCriticalLimit::where('code', 'CL-0005')->first()->expression());
    }

    public function test_seeded_libraries_carry_english_from_the_glossary(): void
    {
        $limit = HaccpCriticalLimit::where('code', 'CL-0001')->first();
        $this->assertSame('≥72°C for ≥15 seconds.', $limit->getTranslation('critical_text', 'en'));
        $this->assertSame('Pathogens', $limit->getTranslation('hazard_name', 'en'));

        $this->assertSame('Measurement / observation', HaccpControlPoint::where('code', 'CP-0001')->first()->monitoring['monitorHow']['en']);
        $this->assertSame('Bottled drinking water', HaccpTraceTemplate::where('code', 'TR-WTR-001')->first()->getTranslation('name', 'en'));
        $this->assertSame('Team leader', HaccpPlanRef::rows('team')[0]['role']['en']);
        $this->assertSame('Dry legumes', HaccpPlanTemplate::where('key', 'legumes')->first()->product[0]['value']['en']);
    }

    public function test_library_translate_command_fills_only_missing_english(): void
    {
        $template = HaccpPlanTemplate::where('key', 'legumes')->first();
        $flow = $template->flow;
        $flow[0]['step']['en'] = '';
        $flow[1]['step']['en'] = 'Our own wording';
        $template->update(['flow' => $flow]);

        $this->artisan('haccp:library:translate')->assertSuccessful();

        $flow = $template->fresh()->flow;
        $this->assertSame('Material receipt and supplier approval', $flow[0]['step']['en']);
        $this->assertSame('Our own wording', $flow[1]['step']['en']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.haccp.plans.show', ['template' => 'legumes', 'lang' => 'en']))
            ->assertSee('Material receipt and supplier approval')
            ->assertSee('Team leader');
    }

    public function test_translate_command_fills_missing_english_in_the_reference_plans(): void
    {
        $product = Product::factory()->create(['name' => ['ar' => 'ورق عنب معلب'], 'activity' => ['ar' => 'ورق عنب معلب'], 'recall_example' => null]);
        $named = Product::factory()->create(['name' => ['ar' => 'ورق عنب معلب', 'en' => 'Our own name']]);

        $this->artisan('haccp:library:translate')->assertSuccessful();

        $this->assertSame('Canned grape leaves', $product->fresh()->getTranslation('name', 'en', false));
        $this->assertSame('Our own name', $named->fresh()->getTranslation('name', 'en', false));
    }

    public function test_libraries_require_haccp_permission(): void
    {
        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();

        $this->actingAs($viewer, 'admin');

        foreach (['limits', 'points', 'plans', 'trace'] as $library) {
            $this->get(route('admin.haccp.'.$library.'.index'))->assertForbidden();
        }

        $this->post(route('admin.haccp.limits.store'), $this->limitPayload())->assertForbidden();
        $this->put(route('admin.haccp.plans.shared.update'), [])->assertForbidden();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'limits' => ['admin.haccp.limits.edit', 'CL-0001'],
            'points' => ['admin.haccp.points.edit', 'CP-0001'],
            'plans' => ['admin.haccp.plans.edit', 'poultry'],
            'trace' => ['admin.haccp.trace.edit', 'TR-WTR-001'],
        ];
    }

    #[DataProvider('pages')]
    public function test_library_index_and_edit_pages_render(string $route, string $key): void
    {
        $this->actingAs($this->admin, 'admin');

        $this->get(route(str_replace('.edit', '.index', $route)))->assertOk();
        $this->get(route($route, $key))->assertOk()->assertSee($key);
    }

    public function test_limit_create_validates_values_by_operator_and_soft_deletes(): void
    {
        // Seeded codes have gaps (up to CL-0166); a new limit continues after the highest.
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.haccp.limits.store'), $this->limitPayload())
            ->assertRedirect(route('admin.haccp.limits.edit', 'CL-0167'));

        $this->post(route('admin.haccp.limits.store'), $this->limitPayload(['operator' => 'range', 'value_max' => '']))->assertSessionHasErrors('value_max');
        $this->post(route('admin.haccp.limits.store'), $this->limitPayload(['source_url' => 'javascript:alert(1)']))->assertSessionHasErrors('source_url');
        $this->post(route('admin.haccp.limits.store'), $this->limitPayload(['operator' => 'validated', 'value_min' => '']))->assertSessionHasNoErrors();

        $limit = HaccpCriticalLimit::where('code', 'CL-0001')->first();
        $point = HaccpControlPoint::where('critical_limit_id', $limit->id)->first();

        $this->delete(route('admin.haccp.limits.destroy', $limit))->assertRedirect(route('admin.haccp.limits.index'));
        $this->assertSoftDeleted($limit);
        $this->assertSame('CL-0001', $point->fresh()->criticalLimit->code);
    }

    public function test_control_point_approval_gates(): void
    {
        $this->actingAs($this->admin, 'admin');

        $this->post(route('admin.haccp.points.store'), $this->pointPayload(['status' => 'active', 'critical_limit_id' => '']))
            ->assertSessionHasErrors(['critical_limit_id', 'flow_confirmed']);

        $needsValidation = HaccpCriticalLimit::factory()->create(['validation_required' => true]);
        $this->post(route('admin.haccp.points.store'), $this->pointPayload(['status' => 'active', 'flow_confirmed' => '1', 'critical_limit_id' => $needsValidation->id]))
            ->assertSessionHasErrors('limit_validated');

        $this->post(route('admin.haccp.points.store'), $this->pointPayload(['status' => 'active', 'flow_confirmed' => '1']))
            ->assertRedirect(route('admin.haccp.points.edit', 'CP-0017'));

        $point = HaccpControlPoint::where('code', 'CP-0017')->first();
        $this->assertSame(ControlClass::Ccp, $point->control_class);
        $this->assertSame(['significant' => true, 'available' => true, 'designed' => false], $point->decision);
        $this->assertSame(12, $point->riskScore());
        $this->assertTrue($point->isSignificant());
        $this->assertSame(['ar' => 'قياس', 'en' => 'Measure'], $point->monitoring['monitorHow']);

        $this->post(route('admin.haccp.points.store'), $this->pointPayload(['hazard_code' => 'HZ-FAKE']))->assertSessionHasErrors('hazard_code');
    }

    public function test_plan_template_tables_are_whitelisted_and_validated(): void
    {
        $template = HaccpPlanTemplate::where('key', 'cake')->first();
        Sector::factory()->create(['key' => 'Bakery/Pasta']);
        $payload = fn (array $hazards): array => [
            'name' => ['ar' => 'كيك', 'en' => 'Cake'], 'icon' => 'fa-cake-candles', 'doc_no' => 'HACCP-PLS-002', 'version' => '02',
            'status' => 'active', 'key' => 'hijack', 'sectors' => ['Bakery/Pasta'],
            'product' => json_encode($template->product), 'flow' => json_encode($template->flow),
            'hazards' => json_encode($hazards), 'ccps' => json_encode($template->ccps), 'oprps' => json_encode($template->oprps),
        ];

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.haccp.plans.update', $template), $payload([
                ['step' => ['ar' => 'الخبز'], 'type' => 'physical', 's' => 3, 'l' => 2, 'cls' => 'PRP', 'evil' => '<script>', 'hazard' => ['ar' => 'زجاج', 'en' => 'Glass']],
                ['step' => ['ar' => ''], 'type' => '', 's' => null],
            ]))
            ->assertRedirect(route('admin.haccp.plans.edit', 'cake'));

        $template->refresh();
        $this->assertSame('cake', $template->key);
        $this->assertSame(['Bakery/Pasta'], $template->sectors);
        $this->assertCount(1, $template->hazards);
        $this->assertArrayNotHasKey('evil', $template->hazards[0]);
        $this->assertSame(['ar' => 'زجاج', 'en' => 'Glass'], $template->hazards[0]['hazard']);

        $this->put(route('admin.haccp.plans.update', $template), $payload([['type' => 'radioactive']]))->assertSessionHasErrors('hazards');
    }

    public function test_plan_keys_are_unique_even_after_delete_and_preview_has_13_sections_in_both_languages(): void
    {
        $this->actingAs($this->admin, 'admin');
        HaccpPlanTemplate::where('key', 'potato')->first()->delete();

        $this->post(route('admin.haccp.plans.store'), [
            'key' => 'potato', 'name' => ['ar' => 'بطاطس'], 'icon' => 'fa-box', 'doc_no' => 'X', 'version' => '01', 'status' => 'draft',
            'product' => '[]', 'flow' => '[]', 'hazards' => '[]', 'ccps' => '[]', 'oprps' => '[]',
        ])->assertSessionHasErrors('key');

        foreach (['ar', 'en'] as $locale) {
            $response = $this->get(route('admin.haccp.plans.show', ['template' => 'poultry', 'lang' => $locale]))->assertOk();

            foreach (array_keys(__('library.plans.sections', locale: $locale)) as $index => $section) {
                $response->assertSee(($index + 1).'. '.__('library.plans.sections.'.$section, locale: $locale));
            }
        }
    }

    public function test_shared_sections_update_for_every_plan(): void
    {
        $tables = collect(['team', 'method', 'decision', 'prp', 'monitor', 'verify', 'deviation'])
            ->mapWithKeys(fn (string $key): array => [$key => json_encode(HaccpPlanRef::rows($key))])->all();
        $tables['monitor'] = json_encode([['label' => ['ar' => 'التاريخ', 'en' => 'Date'], 'injected' => 1]]);

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.haccp.plans.shared.update'), $tables)
            ->assertRedirect(route('admin.haccp.plans.shared'));

        $this->assertSame([['label' => ['ar' => 'التاريخ', 'en' => 'Date']]], HaccpPlanRef::rows('monitor'));
        $this->get(route('admin.haccp.plans.show', 'cake'))->assertSee('التاريخ');
    }

    public function test_trace_product_create_normalizes_tab_rows(): void
    {
        $records = collect(array_keys(LibrarySchema::traceTabs()))->mapWithKeys(fn (string $tab): array => [$tab => '[]'])->all();
        $records['tr04'] = json_encode([['location' => 'المخزن', 'qtyOnHand' => '12', 'holdStatus' => 'held', 'hack' => 'x']]);

        Sector::factory()->create(['key' => 'Dairy']);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.haccp.trace.store'), ['code' => 'TR-CHS-001', 'name' => ['ar' => 'جبن'], 'sector' => 'Dairy', 'status' => 'active', 'records' => $records])
            ->assertRedirect(route('admin.haccp.trace.edit', 'TR-CHS-001'));
        $this->assertSame('Dairy', HaccpTraceTemplate::where('code', 'TR-CHS-001')->value('sector'));

        $row = HaccpTraceTemplate::where('code', 'TR-CHS-001')->first()->sample_records['tr04'][0];
        $this->assertSame(12, $row['qtyOnHand']);
        $this->assertArrayNotHasKey('hack', $row);

        $records['tr04'] = json_encode([['holdStatus' => 'vanished']]);
        $this->post(route('admin.haccp.trace.store'), ['code' => 'TR-CHS-002', 'name' => ['ar' => 'جبن'], 'status' => 'active', 'records' => $records])
            ->assertSessionHasErrors('records.tr04');
        $this->assertSame(ProgramStatus::Active, HaccpTraceTemplate::where('code', 'TR-CHS-001')->first()->status);
    }
}
