<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\Subscription;
use App\Notifications\SaforaNotice;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use App\Services\Translation\EnglishFiller;
use App\Services\Translation\NameText;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Once;
use Tests\TestCase;

/**
 * Names typed in Arabic only (companies, branches, people, roles) get an English version beside them: the
 * English interface reads it, the Arabic value and the Arabic interface never change, stored copies in the
 * timeline and notifications follow the reader's language, and missing English is filled after the response.
 */
class EnglishNamesTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private Client $client;

    private ClientBranch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->admin = Admin::factory()->create(['name' => 'مدير النظام']);
        $this->client = Client::factory()->active()->create(['company' => 'مخابز الواحة', 'company_en' => 'Al Waha Bakeries']);
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $this->branch = ClientBranch::factory()->for($this->client)->create(['name' => 'فرع الرياض', 'city' => 'الرياض']);
    }

    public function test_the_english_interface_reads_the_english_name_and_the_arabic_one_stays_as_typed(): void
    {
        app()->setLocale('ar');
        $this->assertSame('مخابز الواحة', $this->client->company);

        app()->setLocale('en');
        $this->assertSame('Al Waha Bakeries', $this->client->company);
        $this->assertSame('مخابز الواحة', $this->client->typed('company'));
        $this->assertSame('فرع الرياض', $this->branch->name, 'No English yet: the typed name shows.');

        $this->assertSame('مخابز الواحة', $this->client->fresh()->getAttributes()['company']);
    }

    public function test_a_branch_form_saves_both_languages_and_editing_in_english_keeps_the_arabic(): void
    {
        $this->actingAs($this->admin, 'admin')->withSession(['locale' => 'en'])
            ->put(route('admin.clients.branches.update', [$this->client, $this->branch]), [
                'name' => 'فرع الرياض', 'name_en' => 'Riyadh branch', 'city' => 'الرياض', 'city_en' => 'Riyadh', 'active' => '1',
            ])->assertRedirect();

        $branch = $this->branch->fresh();
        $this->assertSame('فرع الرياض', $branch->getAttributes()['name']);
        $this->assertSame('Riyadh branch', $branch->name_en);
        $this->assertSame('Riyadh', $branch->city_en);

        $this->actingAs($this->admin, 'admin')->withSession(['locale' => 'en'])
            ->get(route('admin.clients.show', $this->client))
            ->assertOk()
            ->assertSee('Riyadh branch');

        $this->actingAs($this->admin, 'admin')->withSession(['locale' => 'en'])
            ->get(route('admin.clients.branches.edit', [$this->client, $this->branch]))
            ->assertOk()
            ->assertSee('value="فرع الرياض"', false)
            ->assertSee('value="Riyadh branch"', false);
    }

    public function test_timeline_entries_and_notifications_follow_the_readers_language(): void
    {
        $this->branch->update(['name_en' => 'Riyadh branch']);
        $log = $this->client->logActivity('branch_created', ['name' => NameText::of($this->branch)], $this->admin);

        $this->assertStringContainsString('فرع الرياض', $log->description('ar'));
        $this->assertStringContainsString('Riyadh branch', $log->description('en'));

        $params = ['company' => NameText::of($this->client, 'company'), 'source' => 'website'];
        app()->setLocale('en');
        $this->assertSame('Al Waha Bakeries', SaforaNotice::localizedParams($params)['company']);
        app()->setLocale('ar');
        $this->assertSame('مخابز الواحة', SaforaNotice::localizedParams($params)['company']);
        $this->assertSame('plain', SaforaNotice::localizedParams(['company' => 'plain'])['company'], 'Older notices keep their text.');
    }

    public function test_english_added_later_reaches_entries_stored_before_it(): void
    {
        $log = $this->client->logActivity('branch_created', ['name' => NameText::of($this->branch)], $this->admin);
        $this->assertStringContainsString('فرع الرياض', $log->description('en'));

        $this->branch->update(['name_en' => 'Riyadh branch']);
        Once::flush();

        $this->assertStringContainsString('Riyadh branch', $log->fresh()->description('en'));
    }

    public function test_draft_notes_are_shown_in_the_readers_language(): void
    {
        $note = PlanDraftBuilder::message('assistant.upload.no_stages', ['product' => 'N001']);

        app()->setLocale('en');
        $this->assertSame(__('assistant.upload.no_stages', ['product' => 'N001'], 'en'), PlanDraftBuilder::say($note));
        app()->setLocale('ar');
        $this->assertSame(__('assistant.upload.no_stages', ['product' => 'N001'], 'ar'), PlanDraftBuilder::say($note));
        $this->assertSame('ملاحظة قديمة', PlanDraftBuilder::say('ملاحظة قديمة'));
    }

    public function test_missing_english_is_filled_after_the_response_without_touching_typed_english(): void
    {
        config(['assistant.english_fill.enabled' => true, 'assistant.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'text', 'text' => json_encode(['english' => ['Jeddah branch', 'Jeddah']])]],
            'stop_reason' => 'end_turn',
        ])]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.clients.branches.store', $this->client), [
                'name' => 'فرع جدة', 'city' => 'جدة', 'manager' => 'Omar', 'address' => 'Street 5', 'active' => '1',
            ])->assertRedirect();

        $branch = ClientBranch::query()->where('name', 'فرع جدة')->sole();
        $this->assertSame('Jeddah branch', $branch->name_en);
        $this->assertSame('Jeddah', $branch->city_en);
        $this->assertNull($branch->manager_en, 'Text already in English needs no translation.');
        $this->assertSame('فرع جدة', $branch->getAttributes()['name']);
        Http::assertSent(fn (Request $request): bool => str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE), 'فرع جدة'));

        $this->branch->update(['name_en' => 'My own English']);
        $this->assertSame([], array_filter(app(EnglishFiller::class)->missing($this->branch->fresh()), fn (array $item): bool => $item['field'] === 'name'));
    }

    public function test_the_fill_command_lists_what_is_missing_without_calling_claude(): void
    {
        Http::fake();
        ClientUser::factory()->for($this->client)->create(['name' => 'المالك']);

        $this->artisan('safora:english:fill', ['--dry-run' => true])->assertSuccessful();

        Http::assertNothingSent();
        $this->assertNull($this->branch->fresh()->name_en);
    }
}
