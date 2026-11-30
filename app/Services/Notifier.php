<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\ClientUserRole;
use App\Models\Admin;
use App\Models\Client;
use App\Models\ClientRequest;
use App\Models\ClientUser;
use App\Notifications\SaforaNotice;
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
            ['company' => $client->company, 'source' => __('clients.sources.'.$client->source->value)],
            route('admin.clients.show', $client, absolute: false),
            'fa-building-circle-arrow-right',
            'amber',
        ));
    }

    public function productRequested(ClientRequest $request): void
    {
        Notification::send($this->approvers(), new SaforaNotice(
            'product_requested',
            ['company' => $request->client->company, 'name' => $request->payload['name'] ?? '', 'branch' => $request->branch?->name],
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
        $agent = $client->agent;

        if ($agent !== null && $agent->active) {
            $agent->notify(new SaforaNotice(
                'agent_client_'.$event,
                ['company' => $client->company, 'reason' => $client->status_reason],
                route('agent.clients.show', $client, absolute: false),
                'fa-building-user',
                $tone,
            ));
        }

        if ($event === 'approved') {
            Notification::send($this->owners($client), new SaforaNotice(
                'client_approved',
                ['company' => $client->company],
                route('portal.home', absolute: false),
                'fa-circle-check',
                'emerald',
            ));
        }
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
