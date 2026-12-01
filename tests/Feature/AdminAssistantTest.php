<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\StageHazardClass;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\AssistantConversation;
use App\Models\GeneralHazard;
use App\Models\PlanDraft;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;
use App\Services\Haccp\Drafts\DraftException;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * The admin chat assistant (Claude faked with Http::fake()): who sees it, the tool loop, drafts built on a library
 * product, and the rule that a critical limit value never comes from the model.
 */
class AdminAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['assistant.enabled' => true, 'assistant.api_key' => 'test-key', 'assistant.base_url' => 'https://claude.test']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function text(string $text): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function toolUse(string $name, array $input, string $id = 'toolu_1'): array
    {
        return ['content' => [['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]], 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5]];
    }

    private function signIn(): Admin
    {
        $admin = Admin::factory()->create();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * A library product "سمبوسة لحم" with a frying stage whose CCP hazard has a 72 °C limit.
     *
     * @return array{product: Product, hazard: GeneralHazard, limit: StageCriticalLimit}
     */
    private function libraryProduct(): array
    {
        $sector = Sector::factory()->create(['key' => 'SEC-05']);
        $storage = StorageType::factory()->create(['code' => 'FROZEN']);
        $product = Product::factory()->create(['code' => 'PRD-0040', 'name' => ['ar' => 'سمبوسة لحم'], 'sector_id' => $sector->id, 'storage_type_id' => $storage->id]);
        $receive = ProductStage::factory()->create(['product_id' => $product->id, 'code' => 'P040-S01', 'sequence' => 1, 'name' => ['ar' => 'استلام الخامات']]);
        $fry = ProductStage::factory()->create(['product_id' => $product->id, 'code' => 'P040-S02', 'sequence' => 2, 'name' => ['ar' => 'القلي']]);
        $hazard = GeneralHazard::factory()->create(['code' => 'LH-07', 'name' => ['ar' => 'بقاء الممرضات']]);
        StageHazard::factory()->create(['stage_id' => $receive->id, 'general_hazard_id' => GeneralHazard::factory()->create(['code' => 'LH-01'])->id, 'plan_class' => StageHazardClass::Prp]);
        $stageHazard = StageHazard::factory()->create(['stage_id' => $fry->id, 'general_hazard_id' => $hazard->id, 'severity' => 5, 'likelihood' => 3, 'plan_class' => StageHazardClass::Ccp]);
        $limit = StageCriticalLimit::factory()->create(['stage_hazard_id' => $stageHazard->id, 'code' => '040-LC-0001-1', 'card' => '040-LC-0001', 'target_value' => 72]);

        return ['product' => $product, 'hazard' => $hazard, 'limit' => $limit];
    }

    public function test_the_bubble_and_the_endpoints_follow_the_switch_and_the_permission(): void
    {
        $this->signIn();
        $this->get(route('admin.reference.products.index'))->assertOk()->assertSee('admin-assistant-input', false);

        config(['assistant.enabled' => false]);
        $this->get(route('admin.reference.products.index'))->assertOk()->assertDontSee('admin-assistant-input', false);
        $this->postJson(route('admin.assistant.message'), ['message' => 'hi'])->assertNotFound();

        config(['assistant.enabled' => true]);
        $clientsOnly = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create(['is_super_admin' => false]);
        $this->actingAs($clientsOnly, 'admin');
        $this->postJson(route('admin.assistant.message'), ['message' => 'hi'])->assertForbidden();
        $this->get(route('admin.reference.plan-drafts.index'))->assertForbidden();
    }

    public function test_runs_a_tool_and_returns_the_answer(): void
    {
        $this->signIn();
        $this->libraryProduct();

        Http::fake(['claude.test/*' => Http::sequence()
            ->push(self::toolUse('find_similar_products', ['name' => 'سمبوسة دجاج مجمدة']))
            ->push(self::text('أقرب منتج: PRD-0040 سمبوسة لحم.'))]);

        $this->postJson(route('admin.assistant.message'), ['message' => 'ضيف سمبوسة دجاج مجمدة'])
            ->assertOk()
            ->assertJson(['reply' => 'أقرب منتج: PRD-0040 سمبوسة لحم.']);

        $recorded = Http::recorded();
        $this->assertCount(2, $recorded);
        [$first] = $recorded[0];
        $this->assertSame('test-key', $first->header('x-api-key')[0]);
        $this->assertContains('create_draft', array_column($first['tools'], 'name'));

        [$second] = $recorded[1];
        $result = collect($second['messages'])->last()['content'][0];
        $this->assertSame('tool_result', $result['type']);
        $this->assertSame('PRD-0040', json_decode($result['content'], true)['products'][0]['code']);

        $conversation = AssistantConversation::sole();
        $this->assertSame(1, $conversation->user_messages);
        $this->assertCount(4, $conversation->messages);
    }

    public function test_a_draft_built_on_a_library_product_copies_its_plan_and_shows_a_card(): void
    {
        $admin = $this->signIn();
        $this->libraryProduct();

        Http::fake(['claude.test/*' => Http::sequence()
            ->push(self::toolUse('create_draft', ['name_ar' => 'سمبوسة دجاج', 'sector' => 'SEC-05', 'storage' => 'FROZEN', 'base_product' => 'PRD-0040']))
            ->push(self::text('جهزت المسودة.'))]);

        $response = $this->postJson(route('admin.assistant.message'), ['message' => 'ضيف سمبوسة دجاج'])->assertOk();

        $draft = PlanDraft::sole();
        $this->assertSame($admin->id, $draft->admin_id);
        $this->assertSame(PlanDraft::STATUS_DRAFT, $draft->status);
        $this->assertSame(['استلام الخامات', 'القلي'], array_map(fn (array $stage): string => $stage['name']['ar'], $draft->data['stages']));
        $fry = $draft->data['stages'][1];
        $this->assertSame('similar', $fry['origin']['type']);
        $this->assertSame('PRD-0040 · P040-S02', $fry['origin']['ref']);
        $this->assertSame(72.0, (float) $fry['hazards'][0]['limits'][0]['fields']['target_value']);
        $this->assertSame('PRD-0040 · 040-LC-0001-1', $fry['hazards'][0]['limits'][0]['origin']['ref']);
        $this->assertSame(0, Product::query()->where('code', '!=', 'PRD-0040')->count(), 'nothing reaches the library');

        $response->assertJsonPath('ui.0.type', 'draft')->assertJsonPath('ui.0.code', $draft->code);
    }

    public function test_copy_limit_takes_the_values_from_the_library_not_from_the_model(): void
    {
        $this->signIn();
        ['limit' => $limit] = $this->libraryProduct();
        $draft = PlanDraft::factory()->create();
        $builder = new PlanDraftBuilder($draft->data);
        $stage = $builder->addStage(['ar' => 'القلي'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $hazard = $builder->addHazard($stage, 'LH-07', null, 5, 3, 'CCP', null, PlanDraftBuilder::origin('admin', 'chat'));
        $draft->update(['data' => $builder->data()]);

        Http::fake(['claude.test/*' => Http::sequence()
            ->push(self::toolUse('edit_draft', ['draft' => $draft->code, 'operations' => [
                ['op' => 'copy_limit', 'hazard' => $hazard, 'limit_code' => $limit->code, 'admin_asked' => true, 'target_value' => 50],
            ]]))
            ->push(self::text('نسخت الحد.'))]);

        $this->postJson(route('admin.assistant.message'), ['message' => 'انسخ حد القلي'])->assertOk();

        $copied = $draft->refresh()->data['stages'][0]['hazards'][0]['limits'][0];
        $this->assertSame(72.0, (float) $copied['fields']['target_value']);
        $this->assertSame('accepted', $copied['status']);
    }

    public function test_the_model_cannot_write_a_limit_value(): void
    {
        $this->signIn();
        $this->libraryProduct();
        $draft = PlanDraft::factory()->create();
        $builder = new PlanDraftBuilder($draft->data);
        $stage = $builder->addStage(['ar' => 'القلي'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $hazard = $builder->addHazard($stage, 'LH-07', null, 5, 3, 'CCP', null, PlanDraftBuilder::origin('admin', 'chat'));
        $draft->update(['data' => $builder->data()]);
        $before = $draft->refresh()->data;

        Http::fake(['claude.test/*' => Http::sequence()
            ->push(self::toolUse('edit_draft', ['draft' => $draft->code, 'operations' => [
                ['op' => 'add_limit', 'hazard' => $hazard, 'operator' => '>=', 'target_value' => 75, 'unit' => '°C'],
            ]]))
            ->push(self::text('لا أستطيع كتابة قيمة حد.'))]);

        $this->postJson(route('admin.assistant.message'), ['message' => 'حط الحد 75 درجة'])->assertOk();

        [$second] = Http::recorded()[1];
        $result = collect($second['messages'])->last()['content'][0];
        $this->assertTrue($result['is_error']);
        $this->assertStringContainsString('copy_limit', $result['content']);
        $this->assertSame($before, $draft->refresh()->data);

        // And the builder refuses a limit with a value from any other origin, however it got into the data.
        $data = $before;
        $data['stages'][0]['hazards'][0]['limits'][] = ['key' => 'k99', 'fields' => ['operator' => '>=', 'target_value' => 75], 'origin' => PlanDraftBuilder::origin('assistant', ''), 'status' => 'accepted'];
        $this->expectException(DraftException::class);
        (new PlanDraftBuilder($data))->data();
    }

    public function test_the_assistants_own_suggestions_wait_for_the_admin(): void
    {
        $this->signIn();
        $this->libraryProduct();
        $draft = PlanDraft::factory()->create();
        $builder = new PlanDraftBuilder($draft->data);
        $stage = $builder->addStage(['ar' => 'القلي'], false, PlanDraftBuilder::origin('admin', 'chat'));
        $draft->update(['data' => $builder->data()]);

        Http::fake(['claude.test/*' => Http::sequence()
            ->push(self::toolUse('edit_draft', ['draft' => $draft->code, 'operations' => [
                ['op' => 'add_hazard', 'stage' => $stage, 'hazard_code' => 'LH-07', 'severity' => 5, 'likelihood' => 3, 'admin_asked' => false, 'reason' => 'القلي خطوة قتل الممرضات'],
                ['op' => 'add_stage', 'name_ar' => 'التبريد السريع', 'after' => $stage, 'admin_asked' => false, 'reason' => 'بعد القلي'],
            ]]))
            ->push(self::text('أضفت اقتراحين.'))]);

        $this->postJson(route('admin.assistant.message'), ['message' => 'كمّل الخطة'])->assertOk();

        $data = $draft->refresh()->data;
        $this->assertSame('suggested', $data['stages'][0]['hazards'][0]['status']);
        $this->assertSame('assistant', $data['stages'][0]['hazards'][0]['origin']['type']);
        $this->assertSame('القلي خطوة قتل الممرضات', $data['stages'][0]['hazards'][0]['origin']['reason']);
        $this->assertSame('suggested', $data['stages'][1]['status']);
    }

    public function test_the_conversation_continues_in_the_session_and_resets(): void
    {
        $this->signIn();

        Http::fake(['claude.test/*' => Http::sequence()
            ->push(self::text('أهلاً'))
            ->push(self::text('تمام'))
            ->push(self::text('محادثة جديدة'))]);

        $chat = $this->postJson(route('admin.assistant.message'), ['message' => 'مرحبا'])->assertOk()->json('chat');
        $this->assertNotSame('', $chat);
        $this->postJson(route('admin.assistant.message'), ['message' => 'شكرا'])->assertOk()->assertJsonPath('chat', $chat);
        $this->assertSame(1, AssistantConversation::count());
        $this->assertSame(2, AssistantConversation::sole()->user_messages);

        $this->postJson(route('admin.assistant.reset'))->assertOk();
        $this->postJson(route('admin.assistant.message'), ['message' => 'من جديد'])->assertOk();
        $this->assertSame(2, AssistantConversation::count());
    }

    public function test_an_api_failure_gives_a_friendly_answer(): void
    {
        $this->signIn();
        Sleep::fake();
        Http::fake(['claude.test/*' => Http::response(['error' => ['message' => 'overloaded']], 529)]);

        $this->postJson(route('admin.assistant.message'), ['message' => 'مرحبا'])
            ->assertStatus(503)
            ->assertJson(['reply' => __('assistant.error'), 'error' => true]);
    }
}
