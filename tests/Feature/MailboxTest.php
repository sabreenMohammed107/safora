<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\MailAttachment;
use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\MailParticipant;
use App\Models\MailThread;
use App\Models\Plan;
use App\Models\Subscription;
use App\Notifications\SaforaNotice;
use App\Services\Mailbox\MessageTranslator;
use App\Services\PortalSession;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The in-app mailbox between admins, agents and company users: who may write to whom, the one-company-
 * per-thread rule, replies, folders, read receipts, attachments, drafts and the bell notifications.
 */
class MailboxTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private Agent $agency;

    private Client $client;

    private ClientBranch $riyadh;

    private ClientBranch $jeddah;

    private ClientUser $owner;

    private ClientUser $riyadhUser;

    private ClientUser $jeddahUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->admin = Admin::factory()->create(['name' => 'مدير النظام']);
        $this->agency = Agent::factory()->create(['name' => 'وكالة النور']);
        $this->client = $this->company('مخابز الواحة', $this->agency);
        $this->riyadh = ClientBranch::factory()->for($this->client)->create(['name' => 'فرع الرياض']);
        $this->jeddah = ClientBranch::factory()->for($this->client)->create(['name' => 'فرع جدة']);
        $this->owner = ClientUser::factory()->for($this->client)->create(['name' => 'المالك']);
        $this->riyadhUser = ClientUser::factory()->forBranch($this->riyadh)->create(['name' => 'موظف الرياض']);
        $this->jeddahUser = ClientUser::factory()->forBranch($this->jeddah)->create(['name' => 'موظف جدة']);
    }

    private function company(string $name, ?Agent $agent = null): Client
    {
        $client = Client::factory()->active()->create(['company' => $name, 'agent_id' => $agent?->id]);
        Subscription::factory()->for($client)->create(['plan_id' => Plan::where('code', Plan::HACCP)->value('id')]);

        return $client;
    }

    private function asClient(ClientUser $user): static
    {
        $this->flushSession();

        return $this->actingAs($user, 'client')->withSession([PortalSession::BRANCH_KEY => $user->branch_id ?? $this->riyadh->id]);
    }

    private function asAdmin(?Admin $admin = null): static
    {
        $this->flushSession();

        return $this->actingAs($admin ?? $this->admin, 'admin');
    }

    private function asAgent(Agent $agent): static
    {
        $this->flushSession();

        return $this->actingAs($agent, 'agent');
    }

    public function test_an_admin_writes_to_one_branch_with_a_cc_and_everyone_is_notified(): void
    {
        Notification::fake();
        $colleague = Admin::factory()->create();
        ClientUser::supportAccountFor($this->client, $this->admin);

        $this->asAdmin()->post(route('admin.mailbox.store'), [
            'to' => ['branch:'.$this->riyadh->id],
            'cc' => ['admin:'.$colleague->id],
            'subject' => 'زيارة تفتيش',
            'body' => 'نرجو تجهيز سجلات الحرارة.',
        ])->assertRedirect();

        $thread = MailThread::sole();
        $this->assertSame($this->client->id, $thread->client_id);
        $message = $thread->messages()->sole();
        $this->assertEqualsCanonicalizing(
            [ClientUser::class.':'.$this->riyadhUser->id.':to', Admin::class.':'.$colleague->id.':cc'],
            $message->recipients->map(fn ($recipient) => $recipient->recipient_type.':'.$recipient->recipient_id.':'.$recipient->kind)->all(),
        );
        Notification::assertSentTo([$this->riyadhUser, $colleague], SaforaNotice::class, fn (SaforaNotice $notice) => $notice->key === 'mail_received');
        Notification::assertNotSentTo([$this->jeddahUser, $this->owner], SaforaNotice::class);

        $this->asClient($this->riyadhUser)->get(route('portal.mailbox.index'))->assertOk()->assertSee('زيارة تفتيش');
        $this->asClient($this->jeddahUser)->get(route('portal.mailbox.show', $thread))->assertNotFound();
    }

    public function test_a_client_user_writes_to_colleagues_the_safora_team_and_its_agent_but_not_to_other_companies(): void
    {
        $teamAdmin = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::MailboxTeam])->create())->create();
        $otherAdmin = Admin::factory()->withRole()->create();
        $stranger = ClientUser::factory()->for($this->company('شركة أخرى'))->create();

        $this->asClient($this->riyadhUser)->post(route('portal.mailbox.store'), [
            'to' => ['client_user:'.$stranger->id], 'subject' => 'x', 'body' => 'y',
        ])->assertSessionHasErrors('to.0');
        $this->asClient($this->riyadhUser)->post(route('portal.mailbox.store'), [
            'to' => ['admin:'.$this->admin->id], 'subject' => 'x', 'body' => 'y',
        ])->assertSessionHasErrors('to.0');

        $this->asClient($this->riyadhUser)->post(route('portal.mailbox.store'), [
            'to' => ['team', 'agency:'.$this->agency->id], 'cc' => ['client_user:'.$this->owner->id], 'subject' => 'استفسار', 'body' => 'عندنا سؤال عن الخطة.',
        ])->assertRedirect();

        $thread = MailThread::sole();
        $people = $thread->participants->map(fn (MailParticipant $p) => $p->participant_type.':'.$p->participant_id)->all();
        $this->assertContains(Admin::class.':'.$teamAdmin->id, $people);
        $this->assertContains(Admin::class.':'.$this->admin->id, $people, 'Super admins hold mailbox.team.');
        $this->assertNotContains(Admin::class.':'.$otherAdmin->id, $people);
        $this->assertContains(Agent::class.':'.$this->agency->id, $people);
        $this->assertContains(ClientUser::class.':'.$this->owner->id, $people);
        $this->assertSame($this->client->id, $thread->client_id, 'The agent of the company joins its thread.');
    }

    public function test_an_agent_writing_to_all_its_clients_sends_one_private_thread_per_company(): void
    {
        $member = Agent::factory()->memberOf($this->agency)->create();
        $second = $this->company('مطاعم السعادة', $this->agency);
        $secondUser = ClientUser::factory()->for($second)->create();
        $notMine = ClientUser::factory()->for($this->company('عميل وكيل آخر', Agent::factory()->create()))->create();

        $this->asAgent($member)->post(route('agent.mailbox.store'), [
            'to' => ['my_clients'], 'cc' => ['agent:'.$this->agency->id], 'subject' => 'تحديث الأسعار', 'body' => 'أسعار جديدة من الشهر القادم.',
        ])->assertRedirect(route('agent.mailbox.index', ['folder' => 'sent']));

        $this->asAgent($this->agency)->get(route('agent.mailbox.index'))->assertOk()->assertSee('تحديث الأسعار')->assertSee(__('mailbox.folders.inbox'));
        $this->asAgent($member)->get(route('agent.mailbox.index', ['folder' => 'sent']))->assertOk()->assertSee('تحديث الأسعار');

        $threads = MailThread::with('participants')->get();
        $this->assertCount(2, $threads);
        $this->assertEqualsCanonicalizing([$this->client->id, $second->id], $threads->pluck('client_id')->all());

        $forSecond = $threads->firstWhere('client_id', $second->id);
        $people = $forSecond->participants->map(fn (MailParticipant $p) => $p->participant_type.':'.$p->participant_id)->all();
        $this->assertContains(ClientUser::class.':'.$secondUser->id, $people);
        $this->assertContains(Agent::class.':'.$this->agency->id, $people, 'The agent\'s own team is on every copy.');
        $this->assertNotContains(ClientUser::class.':'.$this->owner->id, $people);
        $this->assertNotContains(ClientUser::class.':'.$notMine->id, $people);
    }

    public function test_reply_all_reaches_the_sender_and_recipients_and_read_receipts_are_kept(): void
    {
        $this->asAdmin()->post(route('admin.mailbox.store'), [
            'to' => ['client_user:'.$this->riyadhUser->id], 'cc' => ['client_user:'.$this->owner->id], 'subject' => 'متابعة', 'body' => 'أول رسالة',
        ]);
        $thread = MailThread::sole();

        $this->asClient($this->riyadhUser)->get(route('portal.mailbox.show', $thread))->assertOk()->assertSee('أول رسالة');
        $this->assertNotNull(MailMessage::sole()->recipients()->where('recipient_id', $this->riyadhUser->id)->where('recipient_type', ClientUser::class)->value('read_at'));
        $this->assertSame(0, MailParticipant::query()->of($this->riyadhUser)->where('unread', true)->count());

        $this->asClient($this->riyadhUser)->post(route('portal.mailbox.reply', $thread), ['body' => 'تم التنفيذ', 'all' => 1])->assertRedirect();

        $reply = $thread->messages()->get()->last();
        $this->assertEqualsCanonicalizing(
            [Admin::class.':'.$this->admin->id, ClientUser::class.':'.$this->owner->id],
            $reply->recipients->map(fn ($recipient) => $recipient->recipient_type.':'.$recipient->recipient_id)->all(),
        );
        $this->asAdmin()->get(route('admin.mailbox.show', $thread))->assertOk()->assertSee('تم التنفيذ')->assertSee(__('mailbox.receipts.summary', ['read' => 1, 'total' => 2]));
    }

    public function test_folders_are_personal_and_mark_all_read_clears_the_inbox(): void
    {
        $this->asAdmin()->post(route('admin.mailbox.store'), [
            'to' => ['client:'.$this->client->id], 'subject' => 'للجميع', 'body' => 'نص', 'important' => 1,
        ]);
        $thread = MailThread::sole();

        $this->asClient($this->owner)->patch(route('portal.mailbox.update', $thread), ['action' => 'trash'])->assertRedirect();
        $this->assertNotNull(MailParticipant::query()->of($this->owner)->value('trashed_at'));
        $this->assertNull(MailParticipant::query()->of($this->riyadhUser)->value('trashed_at'));
        $this->asClient($this->owner)->get(route('portal.mailbox.index', ['folder' => 'trash']))->assertSee('للجميع');
        $this->asClient($this->riyadhUser)->get(route('portal.mailbox.index', ['folder' => 'important']))->assertSee('للجميع');

        $this->asClient($this->jeddahUser)->post(route('portal.mailbox.read-all'))->assertRedirect();
        $this->assertFalse(MailParticipant::query()->of($this->jeddahUser)->value('unread'));
        $this->assertTrue((bool) MailParticipant::query()->of($this->riyadhUser)->value('unread'));
    }

    public function test_a_participant_gets_a_labelled_temporary_translation_of_a_message(): void
    {
        config(['assistant.translation.enabled' => true, 'assistant.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'thinking', 'thinking' => ''], ['type' => 'text', 'text' => 'Please send the cleaning record today.']],
            'stop_reason' => 'end_turn',
        ])]);

        $this->asAdmin()->post(route('admin.mailbox.store'), [
            'to' => ['client_user:'.$this->riyadhUser->id], 'subject' => 'سجل التنظيف', 'body' => 'أرسل سجل التنظيف اليوم من فضلك.',
        ])->assertRedirect();
        $message = MailMessage::sole();

        $this->asClient($this->riyadhUser)->withSession(['locale' => 'en'])
            ->get(route('portal.mailbox.show', $message->thread))
            ->assertSee('Translate to English')
            ->assertSee('mailTranslation(', false);

        $this->asClient($this->riyadhUser)->withSession(['locale' => 'en'])
            ->postJson(route('portal.mailbox.translate', $message))
            ->assertOk()
            ->assertJson([
                'source' => 'ar', 'target' => 'en', 'direction' => 'ltr',
                'text' => 'Please send the cleaning record today.',
                'original' => 'Original text · Arabic',
            ])
            ->assertJsonPath('notice', fn (string $notice): bool => str_contains($notice, 'written in Arabic') && str_contains($notice, 'machine translation into English'));

        // Cached: the second reader gets it without another API call; the message itself is unchanged
        $this->asClient($this->riyadhUser)->postJson(route('portal.mailbox.translate', $message))->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['model'] === 'claude-opus-5-5'
            && $request['fallbacks'] === 'default'
            && $request->hasHeader('anthropic-beta', 'server-side-fallback-2026-07-01')
            && str_contains($request['messages'][0]['content'], 'into English'));
        $this->assertSame('أرسل سجل التنظيف اليوم من فضلك.', $message->fresh()->body);

        // Not a participant → 404; translation off → no button and 404
        $this->asClient($this->jeddahUser)->postJson(route('portal.mailbox.translate', $message))->assertNotFound();
        config(['assistant.translation.enabled' => false]);
        $this->asClient($this->riyadhUser)->get(route('portal.mailbox.show', $message->thread))->assertDontSee('mailTranslation(', false);
        $this->asClient($this->riyadhUser)->postJson(route('portal.mailbox.translate', $message))->assertNotFound();
    }

    public function test_english_messages_are_translated_to_arabic_and_failures_are_reported(): void
    {
        config(['assistant.translation.enabled' => true, 'assistant.api_key' => 'test-key', 'assistant.retries' => 0]);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [], 'stop_reason' => 'refusal'])]);

        $this->asClient($this->riyadhUser)->post(route('portal.mailbox.store'), [
            'to' => ['client_user:'.$this->owner->id], 'subject' => 'Audit', 'body' => 'The audit is next week.',
        ])->assertRedirect();
        $message = MailMessage::sole();

        $this->asClient($this->owner)->withSession(['locale' => 'ar'])->get(route('portal.mailbox.show', $message->thread))->assertSee('ترجمة إلى العربية');
        $this->asClient($this->owner)->postJson(route('portal.mailbox.translate', $message))
            ->assertStatus(503)
            ->assertJson(['message' => __('mailbox.translate.failed')]);

        $this->assertSame('en', MessageTranslator::language('The audit is next week.'));
        $this->assertSame('ar', MessageTranslator::language('موعد التدقيق next week'));
        $this->assertNull(MessageTranslator::language('123 – 456'));
    }

    public function test_attachments_are_served_to_participants_only_and_forwarding_copies_them(): void
    {
        Storage::fake('local');

        $this->asAdmin()->post(route('admin.mailbox.store'), [
            'to' => ['client_user:'.$this->riyadhUser->id], 'subject' => 'التقرير', 'body' => 'مرفق التقرير',
            'files' => [UploadedFile::fake()->create('report.pdf', 120, 'application/pdf')],
        ])->assertRedirect();

        $attachment = MailAttachment::sole();
        Storage::disk('local')->assertExists($attachment->path);
        $this->asClient($this->riyadhUser)->get(route('portal.mailbox.attachment', $attachment))->assertOk();
        $this->asClient($this->jeddahUser)->get(route('portal.mailbox.attachment', $attachment))->assertNotFound();

        $this->asClient($this->riyadhUser)->post(route('portal.mailbox.forward.store', $attachment->message), [
            'to' => ['client_user:'.$this->jeddahUser->id], 'body' => 'للاطلاع',
        ])->assertRedirect();

        $forwarded = MailMessage::latest('id')->first();
        $this->assertSame('Fwd: التقرير', $forwarded->thread->subject);
        $this->assertStringContainsString('مرفق التقرير', $forwarded->body);
        $this->assertSame(['report.pdf'], $forwarded->attachments->pluck('name')->all());
        $this->asClient($this->jeddahUser)->get(route('portal.mailbox.attachment', $forwarded->attachments->first()))->assertOk();
    }

    public function test_drafts_are_saved_reopened_and_removed_on_send(): void
    {
        $id = $this->asClient($this->riyadhUser)->postJson(route('portal.mailbox.drafts.save'), [
            'mode' => 'new', 'to' => ['client_user:'.$this->owner->id], 'subject' => 'مسودة', 'body' => 'لسه بكتب',
        ])->assertOk()->json('id');

        $draft = MailDraft::findOrFail($id);
        $this->asClient($this->riyadhUser)->get(route('portal.mailbox.index', ['folder' => 'drafts']))->assertSee('مسودة');
        $this->asClient($this->riyadhUser)->get(route('portal.mailbox.create', ['draft' => $id]))->assertOk()->assertSee('لسه بكتب')->assertSee('المالك');
        $this->asClient($this->jeddahUser)->get(route('portal.mailbox.create', ['draft' => $id]))->assertNotFound();

        $this->asClient($this->riyadhUser)->post(route('portal.mailbox.store'), [
            'to' => ['client_user:'.$this->owner->id], 'subject' => 'مسودة', 'body' => 'خلصت', 'draft' => $draft->id,
        ])->assertRedirect();
        $this->assertModelMissing($draft);
    }

    public function test_the_portal_mailbox_is_closed_during_an_admin_visit(): void
    {
        $support = ClientUser::supportAccountFor($this->client, $this->admin);

        $this->flushSession();
        $this->actingAs($support, 'client')
            ->withSession([PortalSession::IMPERSONATOR_KEY => $this->admin->id, PortalSession::BRANCH_KEY => $this->riyadh->id])
            ->get(route('portal.mailbox.index'))
            ->assertForbidden();
    }

    public function test_recipient_search_only_offers_allowed_people(): void
    {
        $stranger = ClientUser::factory()->for($this->company('شركة أخرى'))->create(['name' => 'غريب']);

        $tokens = collect($this->asClient($this->riyadhUser)->getJson(route('portal.mailbox.recipients'))->assertOk()->json('results'))->pluck('token');

        $this->assertContains('client_user:'.$this->owner->id, $tokens);
        $this->assertContains('branch:'.$this->jeddah->id, $tokens);
        $this->assertContains('team', $tokens);
        $this->assertContains('agency:'.$this->agency->id, $tokens);
        $this->assertNotContains('client_user:'.$stranger->id, $tokens);
        $this->assertNotContains('client_user:'.$this->riyadhUser->id, $tokens);
    }
}
