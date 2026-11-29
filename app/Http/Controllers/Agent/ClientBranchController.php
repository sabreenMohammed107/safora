<?php

declare(strict_types=1);

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\BranchRequest;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Services\ClientAccountService;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Branches of the agent's own clients (same rules as the admin screens: plan limits, never deleted).
 */
class ClientBranchController extends Controller
{
    public function __construct(
        private readonly ClientAccountService $accounts,
        private readonly PricingService $pricing,
    ) {}

    public function create(Client $client): View
    {
        return $this->form($client, new ClientBranch(['active' => true]));
    }

    public function store(BranchRequest $request, Client $client): RedirectResponse
    {
        $branch = $this->accounts->createBranch($client, $request->branchData(), $request->user('agent'));

        return redirect()->route('agent.clients.show', $client)
            ->with('status', __('accounts.flash.branch_created', ['name' => $branch->name]));
    }

    public function edit(Client $client, ClientBranch $branch): View
    {
        return $this->form($client, $branch);
    }

    public function update(BranchRequest $request, Client $client, ClientBranch $branch): RedirectResponse
    {
        $this->accounts->updateBranch($branch, $request->branchData(), $request->user('agent'));

        return redirect()->route('agent.clients.show', $client)
            ->with('status', __('accounts.flash.branch_updated', ['name' => $branch->name]));
    }

    public function updateStatus(Request $request, Client $client, ClientBranch $branch): RedirectResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        try {
            $this->accounts->setBranchActive($branch, (bool) $active, $request->user('agent'));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('status', __($branch->active ? 'accounts.flash.branch_activated' : 'accounts.flash.branch_deactivated', ['name' => $branch->name]));
    }

    private function form(Client $client, ClientBranch $branch): View
    {
        $subscription = $client->subscription;

        return view('agent.clients.branch-form', [
            'client' => $client,
            'branch' => $branch,
            'subscription' => $subscription,
            'branchCost' => $subscription ? $this->pricing->additionalBranchCost($subscription, $client->branches()->active()->count()) : null,
        ]);
    }
}
