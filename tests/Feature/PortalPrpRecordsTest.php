<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ProgramStatus;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Models\HaccpProgramCustom;
use App\Models\HaccpProgramGroup;
use App\Models\HaccpRecord;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\PortalSession;
use Database\Seeders\HaccpProgramSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Client PRP programs and the form workspace (Sprint 7): visibility, branch isolation, record
 * validation and status, nonconformities, roles, header and print, and the facility version.
 */
class PortalPrpRecordsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientBranch $branchA;

    private ClientBranch $branchB;

    private ClientUser $owner;

    private ClientUser $branchUser;

    private ClientUser $branchManager;

    private HaccpForm $form;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PlanSeeder::class, HaccpProgramSeeder::class]);
        $this->client = Client::factory()->active()->create();
        HaccpProgramGroup::query()->each(fn (HaccpProgramGroup $group) => $group->categories()->attach($this->client->sector_category_id));
        $this->branchA = ClientBranch::factory()->for($this->client)->create(['name' => 'Riyadh']);
        $this->branchB = ClientBranch::factory()->for($this->client)->create(['name' => 'Jeddah']);
        $this->owner = ClientUser::factory()->for($this->client)->create();
        Subscription::factory()->for($this->client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);
        $roles = ClientRole::createDefaultsFor($this->client);
        $this->branchUser = ClientUser::factory()->forBranch($this->branchA, $roles['branch_user'])->create();
        $this->branchManager = ClientUser::factory()->forBranch($this->branchA, $roles['branch_manager'])->create();

        $this->form = HaccpForm::factory()->create([
            'code' => 'PRP-01-F01', 'eib_code' => 'P01-F01',
            'program_id' => HaccpProgram::where('code', 'PRP-01')->value('id'),
            'title' => ['ar' => 'خريطة المصائد', 'en' => 'Trap map'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function record(array $data = []): array
    {
        return ['data' => ['date' => '2026-11-01', 'c1' => 'T-01', 'result' => 'pass', ...$data]];
    }

    private function asOwnerIn(ClientBranch $branch): static
    {
        return $this->actingAs($this->owner, 'client')->withSession([PortalSession::BRANCH_KEY => $branch->id]);
    }

    public function test_programs_and_forms_are_listed_and_drafts_stay_hidden(): void
    {
        HaccpForm::factory()->draft()->create(['code' => 'PRP-01-F02', 'program_id' => $this->form->program_id]);
        $draftProgram = HaccpProgram::where('code', 'PRP-02')->first();
        $draftProgram->update(['status' => ProgramStatus::Draft]);

        $this->actingAs($this->branchUser, 'client');
        $this->get(route('portal.prp.index'))->assertOk()->assertSee('PRP-01')->assertDontSee($draftProgram->name);
        $this->get(route('portal.prp.show', 'PRP-01'))->assertOk()->assertSee('PRP-01-F01')->assertDontSee('PRP-01-F02');
        $this->get(route('portal.prp.show', 'PRP-02'))->assertNotFound();
        $this->get(route('portal.prp.forms.show', 'PRP-01-F02'))->assertNotFound();

        $this->get(route('portal.prp.index', ['q' => 'P01-F01']))->assertSee('PRP-01-F01');
    }

    public function test_a_company_sees_only_the_groups_linked_to_its_sector(): void
    {
        $this->asOwnerIn($this->branchA)->post(route('portal.prp.records.store', $this->form), $this->record(['result' => 'fail']));
        $record = HaccpRecord::query()->firstOrFail();
        $linked = HaccpProgram::query()->where('code', 'PRP-01')->firstOrFail();
        $hidden = HaccpProgram::query()->where('group_id', '!=', $linked->group_id)->orderBy('code')->firstOrFail();
        $hiddenForm = HaccpForm::factory()->create(['code' => $hidden->code.'-F01', 'program_id' => $hidden->id]);
        $this->client->category->programGroups()->sync([$linked->group_id]);

        $this->get(route('portal.prp.index'))->assertOk()
            ->assertSee(route('portal.prp.show', $linked))
            ->assertDontSee(route('portal.prp.show', $hidden))
            ->assertViewHas('groups', fn ($groups): bool => $groups->sum(fn ($group): int => $group->programs->count()) === HaccpProgram::query()->where('group_id', $linked->group_id)->count());
        $this->get(route('portal.prp.index', ['q' => $hidden->code]))->assertViewHas('matches', fn ($matches): bool => $matches->isEmpty());
        $this->get(route('portal.prp.show', $hidden))->assertNotFound();
        $this->get(route('portal.prp.customize.edit', $hidden))->assertNotFound();
        $this->get(route('portal.prp.forms.show', $hiddenForm))->assertNotFound();
        $this->get(route('portal.prp.forms.print', $hiddenForm))->assertNotFound();
        $this->post(route('portal.prp.records.store', $hiddenForm), $this->record())->assertNotFound();

        // Another company's sector does not open the group for this one.
        Client::factory()->active()->create()->category->programGroups()->attach($hidden->group_id);
        $this->get(route('portal.prp.show', $hidden))->assertNotFound();

        $this->get(route('portal.home'))->assertViewHas('recordCount', 1);
        $this->assertSame(1, HaccpRecord::query()->visibleTo($this->client)->whereKey($record)->count());
    }

    public function test_a_sector_without_links_shows_no_programs_and_keeps_the_records(): void
    {
        $this->asOwnerIn($this->branchA)->post(route('portal.prp.records.store', $this->form), $this->record(['result' => 'fail']));
        HaccpProgramCustom::create(['client_id' => $this->client->id, 'program_id' => $this->form->program_id, 'version' => 1, 'status' => HaccpProgramCustom::DRAFT, 'fields' => []]);
        $groups = $this->client->category->programGroups()->pluck('haccp_program_groups.id')->all();
        $this->client->category->programGroups()->detach();

        $this->get(route('portal.prp.index'))->assertOk()
            ->assertSee(__('prp.none.title'))
            ->assertDontSee('PRP-01')
            ->assertViewHas('counters', ['customized' => 0, 'reviewed' => 0, 'with_records' => 0, 'open_nc' => 0]);
        $this->get(route('portal.prp.forms.show', $this->form))->assertNotFound();
        $this->get(route('portal.home'))->assertOk()->assertViewHas('recordCount', 0);

        $this->client->category->programGroups()->sync($groups);
        $this->get(route('portal.prp.index'))->assertSee('PRP-01')->assertDontSee(__('prp.none.title'));
        $this->get(route('portal.home'))->assertViewHas('recordCount', 1);

        $this->client->update(['sector_category_id' => null]);
        $this->assertSame(0, HaccpProgram::query()->visibleTo($this->client)->count(), 'A company without a sector has no programs.');
    }

    public function test_prp_access_requires_the_permission(): void
    {
        $noAccess = ClientUser::factory()->forBranch($this->branchA, ClientRole::factory()->for($this->client)->granting([])->create())->create();

        $this->actingAs($noAccess, 'client')->get(route('portal.prp.index'))->assertForbidden();
    }

    public function test_complete_and_incomplete_records_and_value_validation(): void
    {
        $this->actingAs($this->branchUser, 'client');

        $this->post(route('portal.prp.records.store', $this->form), $this->record(['injected' => 'x']))
            ->assertRedirect(route('portal.prp.forms.show', $this->form));
        $complete = HaccpRecord::latest('id')->first();
        $this->assertSame('submitted', $complete->status);
        $this->assertSame($this->branchA->id, $complete->branch_id);
        $this->assertArrayNotHasKey('injected', $complete->data);
        $this->assertSame('2026-11-01', $complete->record_date->toDateString());

        $this->post(route('portal.prp.records.store', $this->form), $this->record(['c1' => '']))
            ->assertSessionHas('status', __('prp.record.flash.created_draft'));
        $this->assertSame('draft', HaccpRecord::latest('id')->first()->status);

        $this->post(route('portal.prp.records.store', $this->form), $this->record(['result' => 'excellent', 'date' => '01/11/2026']))
            ->assertSessionHasErrors(['data.result', 'data.date']);
        $this->assertSame(2, HaccpRecord::count());
    }

    public function test_nonconformity_is_open_until_a_capa_number_is_recorded(): void
    {
        $this->actingAs($this->branchUser, 'client')->post(route('portal.prp.records.store', $this->form), $this->record(['result' => 'fail']));
        $record = HaccpRecord::first();
        $this->assertTrue($record->nonconforming);
        $this->assertTrue($record->open_nc);

        $this->get(route('portal.prp.index'))->assertSee(__('prp.counters.open_nc'));
        $this->get(route('portal.prp.forms.show', [$this->form, 'filter' => 'nonconforming']))->assertSee('T-01');

        $this->put(route('portal.prp.records.update', [$this->form, $record]), $this->record(['result' => 'fail', 'capa' => 'CAPA-7']));
        $this->assertFalse($record->fresh()->open_nc);
        $this->assertTrue($record->fresh()->nonconforming);
    }

    public function test_branches_never_see_each_others_records(): void
    {
        $record = HaccpRecord::create([
            'client_id' => $this->client->id, 'branch_id' => $this->branchB->id, 'form_id' => $this->form->id, 'form_code' => $this->form->code,
            'data' => ['c1' => 'JEDDAH-TRAP'], 'status' => 'submitted',
        ]);

        $this->actingAs($this->branchUser, 'client');
        $this->get(route('portal.prp.forms.show', $this->form))->assertOk()->assertDontSee('JEDDAH-TRAP');
        $this->get(route('portal.prp.records.edit', [$this->form, $record]))->assertNotFound();
        $this->put(route('portal.prp.records.update', [$this->form, $record]), $this->record())->assertNotFound();
        $this->get(route('portal.prp.forms.print', $this->form))->assertDontSee('JEDDAH-TRAP');

        $outsider = ClientUser::factory()->for(Client::factory()->active())->create();
        $this->actingAs($outsider, 'client')->get(route('portal.prp.records.edit', [$this->form, $record]))->assertNotFound();
    }

    public function test_the_owner_uploads_a_logo_that_prints_on_the_forms(): void
    {
        Storage::fake('local');

        $this->asOwnerIn($this->branchA)->get(route('portal.prp.forms.print', $this->form))->assertOk()->assertSee('SAFORA')->assertDontSee('data:image');

        $this->actingAs($this->branchManager, 'client')->post(route('portal.account.logo'), ['logo' => UploadedFile::fake()->image('logo.png', 200, 80)])->assertForbidden();
        $this->asOwnerIn($this->branchA)->post(route('portal.account.logo'), ['logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('logo');

        $this->asOwnerIn($this->branchA)->post(route('portal.account.logo'), ['logo' => UploadedFile::fake()->image('logo.png', 200, 80)])
            ->assertRedirect(route('portal.account.edit'));
        $path = $this->client->refresh()->logo_path;
        Storage::disk('local')->assertExists($path);

        $this->asOwnerIn($this->branchA)->get(route('portal.prp.forms.print', $this->form))->assertSee('data:image/png;base64,', false);
        $this->asOwnerIn($this->branchA)->get(route('portal.account.edit'))->assertSee(__('portal.account.logo_replace'));

        $this->asOwnerIn($this->branchA)->post(route('portal.account.logo'), ['logo' => UploadedFile::fake()->image('new.jpg', 100, 100)]);
        Storage::disk('local')->assertMissing($path);

        $this->asOwnerIn($this->branchA)->delete(route('portal.account.logo.destroy'));
        $this->assertNull($this->client->refresh()->logo_path);
    }

    public function test_all_branches_view_must_pick_a_branch_to_work_on_records(): void
    {
        $this->actingAs($this->owner, 'client')
            ->get(route('portal.prp.forms.show', $this->form))
            ->assertRedirect(route('portal.prp.index'))
            ->assertSessionHas('error', __('prp.choose_branch'));

        $this->asOwnerIn($this->branchB)->get(route('portal.prp.forms.show', $this->form))->assertOk()->assertSee('Jeddah');
    }

    public function test_only_roles_with_delete_permission_delete_records(): void
    {
        $this->actingAs($this->branchUser, 'client')->post(route('portal.prp.records.store', $this->form), $this->record());
        $record = HaccpRecord::first();

        $this->delete(route('portal.prp.records.destroy', [$this->form, $record]))->assertForbidden();
        $this->get(route('portal.prp.forms.show', $this->form))->assertDontSee('<input type="hidden" name="_method" value="DELETE">', false);

        $this->actingAs($this->branchManager, 'client')->delete(route('portal.prp.records.destroy', [$this->form, $record]))->assertRedirect();
        $this->assertSoftDeleted($record);
    }

    public function test_the_grid_saves_a_row_as_json_through_the_same_validation(): void
    {
        $this->actingAs($this->branchUser, 'client');

        $this->get(route('portal.prp.forms.show', $this->form))
            ->assertOk()
            ->assertSee('prpGrid(', false)
            ->assertSee(__('prp.grid.add_row'))
            ->assertSee(__('prp.grid.keys.ctrl_d'));

        $created = $this->postJson(route('portal.prp.records.store', $this->form), $this->record(['c1' => '']))
            ->assertCreated()
            ->assertJsonPath('record.status', 'draft')
            ->assertJsonPath('record.data.c1', null)
            ->assertJsonPath('message', __('prp.record.flash.created_draft'));
        $record = HaccpRecord::findOrFail($created->json('record.id'));
        $this->assertSame($this->branchA->id, $record->branch_id);
        $created->assertJsonPath('record.update_url', route('portal.prp.records.update', [$this->form, $record]));

        $this->putJson(route('portal.prp.records.update', [$this->form, $record]), $this->record(['c1' => 'T-09', 'result' => 'fail']))
            ->assertOk()
            ->assertJsonPath('record.status', 'submitted')
            ->assertJsonPath('record.nonconforming', true)
            ->assertJsonPath('record.data.c1', 'T-09');

        $this->putJson(route('portal.prp.records.update', [$this->form, $record]), $this->record(['result' => 'excellent', 'date' => '01/11/2026']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['data.result', 'data.date']);
        $this->assertSame('T-09', $record->fresh()->data['c1']);
    }

    public function test_grid_rows_keep_permissions_branch_and_all_branches_rules(): void
    {
        $this->actingAs($this->branchUser, 'client')->postJson(route('portal.prp.records.store', $this->form), $this->record())->assertCreated();
        $record = HaccpRecord::firstOrFail();

        $this->deleteJson(route('portal.prp.records.destroy', [$this->form, $record]))->assertForbidden();
        $this->actingAs($this->branchManager, 'client')->deleteJson(route('portal.prp.records.destroy', [$this->form, $record]))
            ->assertOk()
            ->assertJsonPath('message', __('prp.record.flash.deleted'));
        $this->assertSoftDeleted($record);

        // The owner's "all branches" view is read-only: no row is saved without an open branch.
        $this->flushSession();
        $this->actingAs($this->owner, 'client')->postJson(route('portal.prp.records.store', $this->form), $this->record())
            ->assertStatus(409)
            ->assertJsonPath('message', __('prp.choose_branch'));
        $this->assertSame(0, HaccpRecord::count());

        $other = HaccpRecord::create([
            'client_id' => $this->client->id, 'branch_id' => $this->branchB->id, 'form_id' => $this->form->id, 'form_code' => $this->form->code,
            'data' => ['c1' => 'JEDDAH-TRAP'], 'status' => 'submitted',
        ]);
        $this->actingAs($this->branchManager, 'client')->putJson(route('portal.prp.records.update', [$this->form, $other]), $this->record())->assertNotFound();
    }

    public function test_copy_last_record_header_and_print(): void
    {
        $this->actingAs($this->branchUser, 'client')->post(route('portal.prp.records.store', $this->form), $this->record(['c1' => 'TRAP-42']));

        $this->get(route('portal.prp.records.create', [$this->form, 'copy' => 1]))->assertOk()->assertSee('TRAP-42');

        $this->put(route('portal.prp.forms.header', $this->form), ['header' => ['record_owner' => 'Laila', 'review_date' => '2026-12-01', 'bogus' => 'x']])
            ->assertRedirect(route('portal.prp.forms.show', $this->form));
        $this->put(route('portal.prp.forms.header', $this->form), ['header' => ['review_date' => 'soon']])->assertSessionHasErrors('header.review_date');

        $this->get(route('portal.prp.forms.print', [$this->form, 'lang' => 'en']))
            ->assertOk()
            ->assertSee('Laila')
            ->assertSee('TRAP-42')
            ->assertSee('Riyadh')
            ->assertSee($this->client->company)
            ->assertSee('<td class="text-center font-mono text-ink/40">30</td>', false);
    }

    public function test_owner_customizes_a_program_with_review_rules_and_restores_it(): void
    {
        $this->actingAs($this->branchManager, 'client')->get(route('portal.prp.customize.edit', 'PRP-01'))->assertForbidden();

        $this->actingAs($this->owner, 'client');
        $this->put(route('portal.prp.customize.update', 'PRP-01'), ['action' => 'reviewed', 'fields' => ['acceptance' => ['ar' => 'معيارنا']]])
            ->assertSessionHasErrors(['review.reference', 'review.approver']);

        $this->put(route('portal.prp.customize.update', 'PRP-01'), ['action' => 'draft', 'fields' => ['acceptance' => ['ar' => 'معيارنا الخاص']]])
            ->assertRedirect(route('portal.prp.show', 'PRP-01'));
        $this->get(route('portal.prp.show', 'PRP-01'))->assertSee('معيارنا الخاص')->assertSee(__('prp.badges.customized'));

        $this->put(route('portal.prp.customize.update', 'PRP-01'), [
            'action' => 'reviewed', 'fields' => ['acceptance' => ['ar' => 'معيارنا الخاص']],
            'review' => ['reference' => 'QM-01', 'evidence' => 'Audit 2026', 'reviewer' => 'Sara', 'approver' => 'Omar'],
        ]);
        $custom = HaccpProgramCustom::first();
        $this->assertTrue($custom->isReviewed());
        $this->assertSame(2, $custom->version);

        $this->delete(route('portal.prp.customize.destroy', 'PRP-01'));
        $this->assertSame(0, HaccpProgramCustom::count());
        $this->get(route('portal.prp.show', 'PRP-01'))->assertDontSee('معيارنا الخاص')->assertSee(__('prp.revision_actions.restored'));
    }
}
