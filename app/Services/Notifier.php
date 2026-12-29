<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\ClientPermission;
use App\Enums\ClientUserRole;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientRequest;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\MailMessage;
use App\Models\Subscription;
use App\Models\Violation;
use App\Notifications\SaforaNotice;
use App\Services\Mailbox\MailPeople;
use App\Services\Translation\NameText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Who hears about what (the bell in the top bar). SAFORA staff who approve clients hear about new
 * clients and product requests; the company's owners (and the requester) about their requests and
 * their account approval; an agent about decisions on the clients they brought. Developer accounts
 * and the hidden support accounts never get notifications. Links are stored relative to the site.
 */
class Notifier
{
    public function clientRegistered(Client $client): void
    {
        Notification::send($this->approvers(), new SaforaNotice(
            'client_registered',
            ['company' => NameText::of($client, 'company'), 'source' => ['ar' => __('clients.sources.'.$client->source->value, [], 'ar'), 'en' => __('clients.sources.'.$client->source->value, [], 'en')]],
            route('admin.clients.show', $client, absolute: false),
            'fa-building-circle-arrow-right',
            'amber',
        ));
    }

    public function productRequested(ClientRequest $request): void
    {
        Notification::send($this->approvers(), new SaforaNotice(
            'product_requested',
            ['company' => NameText::of($request->client, 'company'), 'name' => $request->payload['name'] ?? '', 'branch' => NameText::of($request->branch)],
            route('admin.requests.index', absolute: false),
            'fa-box-open',
            'amber',
        ));
    }

    public function productRequestDecided(ClientRequest $request, bool $approved): void
    {
        $recipients = $this->owners($request->client)
            ->push($request->requester)
            ->filter(fn (?ClientUser $user): bool => $user !== null && $user->active && ! $user->isSupportAccount())
            ->unique('id')
            ->values();

        Notification::send($recipients, new SaforaNotice(
            $approved ? 'product_request_approved' : 'product_request_rejected',
            ['name' => $request->payload['name'] ?? '', 'note' => $request->review_note],
            route('portal.product-requests.index', absolute: false),
            $approved ? 'fa-circle-check' : 'fa-circle-xmark',
            $approved ? 'emerald' : 'rose',
        ));
    }

    /**
     * An admin decided on a client account (approved, rejected, suspended, reactivated): its agent hears
     * about it, and on approval the company's owners too.
     */
    public function clientDecided(Client $client, string $event): void
    {
        $tone = in_array($event, ['approved', 'reactivated'], true) ? 'emerald' : 'rose';
        Notification::send($this->agentTeam($client), new SaforaNotice(
            'agent_client_'.$event,
            ['company' => NameText::of($client, 'company'), 'reason' => $client->status_reason],
            route('agent.clients.show', $client, absolute: false),
            'fa-building-user',
            $tone,
        ));

        if ($event === 'approved') {
            Notification::send($this->owners($client), new SaforaNotice(
                'client_approved',
                ['company' => NameText::of($client, 'company')],
                route('portal.home', absolute: false),
                'fa-circle-check',
                'emerald',
            ));
        }
    }

    /**
     * The client confirmed its bank transfer: the portal is open, the approvers and its agent are told.
     */
    public function clientPaid(Subscription $subscription): void
    {
        $client = $subscription->client;
        $params = [
            'company' => NameText::of($client, 'company'),
            'amount' => (string) $subscription->paid_amount,
            'cycle' => $subscription->cycle->value,
        ];

        Notification::send($this->approvers(), new SaforaNotice(
            'client_paid',
            $params,
            route('admin.clients.show', $client, absolute: false),
            'fa-money-bill-transfer',
            'emerald',
        ));

        Notification::send($this->agentTeam($client), new SaforaNotice(
            'agent_client_paid',
            $params,
            route('agent.clients.show', $client, absolute: false),
            'fa-money-bill-transfer',
            'emerald',
        ));
    }

    /**
     * An employee reported a violation: the company users who follow up violations in that branch
     * (owners, and managers of the branch) are told, except the reporter.
     */
    public function violationReported(Violation $violation): void
    {
        $recipients = $violation->client->users()
            ->where('active', true)
            ->get()
            ->filter(fn (ClientUser $user): bool => $user->id !== $violation->reported_by
                && $user->hasPermission(ClientPermission::ViolationsManage)
                && ($user->isOwner() || $user->branch_id === $violation->branch_id));

        Notification::send($recipients, new SaforaNotice(
            'violation_reported',
            ['code' => $violation->code, 'branch' => NameText::of($violation->branch), 'location' => $violation->location],
            route('portal.violations.show', $violation, absolute: false),
            'fa-triangle-exclamation',
            'rose',
        ));
    }

    /**
     * The daily expiry run: the branch's owners and the users who manage its employees hear about health
     * certificates and trainings that expire soon or have expired. One item links to the employee, several
     * to the list.
     *
     * @param  list<array{employee: Employee, document: string, date: string, days: int}>  $items
     */
    public function employeeDocumentsExpiring(ClientBranch $branch, array $items): void
    {
        $recipients = $branch->client->users()
            ->where('active', true)
            ->get()
            ->filter(fn (ClientUser $user): bool => $user->hasPermission(ClientPermission::EmployeesManage)
                && ($user->isOwner() || $user->branch_id === $branch->id));

        if ($recipients->isEmpty() || $items === []) {
            return;
        }

        $expired = count(array_filter($items, fn (array $item): bool => $item['days'] < 0));

        if (count($items) === 1) {
            $item = $items[0];
            $notice = new SaforaNotice(
                $item['days'] < 0 ? 'employee_document_expired' : 'employee_document_expiring',
                ['name' => $item['employee']->name, 'document' => $item['document'], 'date' => $item['date'], 'days' => max(0, $item['days'])],
                route('portal.employees.show', $item['employee'], absolute: false),
                'fa-id-card',
                $item['days'] < 0 ? 'rose' : 'amber',
            );
        } else {
            $notice = new SaforaNotice(
                'employee_documents_expiring',
                ['count' => count($items), 'expired' => $expired, 'branch' => NameText::of($branch)],
                route('portal.employees.index', ['tab' => $expired > 0 ? 'expired' : 'expiring'], absolute: false),
                'fa-id-card',
                $expired > 0 ? 'rose' : 'amber',
            );
        }

        Notification::send($recipients, $notice);
    }

    /**
     * The manager recorded the corrective action: the reporter is told the violation is closed.
     */
    public function violationResolved(Violation $violation): void
    {
        $reporter = $violation->reporter;

        if ($reporter === null || ! $reporter->active || $reporter->isSupportAccount() || $reporter->id === $violation->resolved_by) {
            return;
        }

        $reporter->notify(new SaforaNotice(
            'violation_resolved',
            ['code' => $violation->code],
            route('portal.violations.show', $violation, absolute: false),
            'fa-circle-check',
            'emerald',
        ));
    }

    /**
     * An admin recorded the payment: the company's owners are told their portal is open.
     */
    public function paymentRecorded(Subscription $subscription): void
    {
        Notification::send($this->owners($subscription->client), new SaforaNotice(
            'payment_recorded',
            ['company' => NameText::of($subscription->client, 'company')],
            route('portal.home', absolute: false),
            'fa-circle-check',
            'emerald',
        ));
    }

    /**
     * A mailbox message arrived: each recipient is told in their own area, important ones in red.
     *
     * @param  Collection<int, Model>  $recipients
     */
    public function mailReceived(MailMessage $message, Model $sender, Collection $recipients): void
    {
        foreach ($recipients->groupBy(fn ($person): string => MailPeople::area($person)) as $area => $people) {
            Notification::send($people, new SaforaNotice(
                $message->important ? 'mail_received_important' : 'mail_received',
                ['sender' => NameText::of($sender), 'subject' => $message->thread->subject],
                route($area.'.mailbox.show', $message->thread_id, absolute: false),
                $message->important ? 'fa-circle-exclamation' : 'fa-envelope',
                $message->important ? 'rose' : 'teal',
            ));
        }
    }

    /**
     * The active logins of the client's agent: the main account and its team members.
     *
     * @return Collection<int, Agent>
     */
    private function agentTeam(Client $client): Collection
    {
        return $client->agent?->activeTeam()->toBase() ?? collect();
    }

    /**
     * Active, visible staff allowed to approve clients and requests.
     *
     * @return Collection<int, Admin>
     */
    private function approvers(): Collection
    {
        return Admin::query()->visible()->where('active', true)->get()
            ->filter(fn (Admin $admin): bool => $admin->hasPermission(AdminPermission::ClientsApprove))
            ->values()
            ->toBase();
    }

    /**
     * @return Collection<int, ClientUser>
     */
    private function owners(Client $client): Collection
    {
        return $client->users()->where('role', ClientUserRole::Owner)->where('active', true)->get()->toBase();
    }
}
