<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\BranchRequest;
use App\Models\ClientBranch;
use App\Services\ClientAccountService;
use App\Services\PortalSession;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Branches managed by the company from the portal (02_CLIENT_PORTAL.md "حسابي"), showing the
 * extra-branch cost. Requires branches.manage; {companyBranch} resolves within the company only.
 */
class CompanyBranchController extends Controller
{
    public function __construct(
        private readonly PortalSession $portal,
        private readonly ClientAccountService $accounts,
        private readonly PricingService $pricing,
    ) {}

    public function index(): View
    {
        $client = $this->portal->user()->client;
        $subscription = $client->subscription;
        $activeCount = $client->branches()->active()->count();

        return view('portal.branches.index', [
            'branches' => $client->branches()->withCount('users')->orderBy('code')->get(),
            'subscription' => $subscription,
            'activeCount' => $activeCount,
            'quote' => $subscription ? $this->pricing->quoteSubscription($subscription, $activeCount) : null,
            'branchCost' => $subscription ? $this->pricing->additionalBranchCost($subscription, $activeCount) : null,
        ]);
    }

    public function create(): View
    {
        return $this->form(new ClientBranch(['active' => true]));
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $branch = $this->accounts->createBranch($this->portal->user()->client, $request->branchData(), $this->portal->user());

        return redirect()->route('portal.branches.index')->with('status', __('accounts.flash.branch_created', ['name' => $branch->name]));
    }

    public function edit(ClientBranch $companyBranch): View
    {
        return $this->form($companyBranch);
    }

    public function update(BranchRequest $request, ClientBranch $companyBranch): RedirectResponse
    {
        $this->accounts->updateBranch($companyBranch, $request->branchData(), $this->portal->user());

        return redirect()->route('portal.branches.index')->with('status', __('accounts.flash.branch_updated', ['name' => $companyBranch->name]));
    }

    public function updateStatus(Request $request, ClientBranch $companyBranch): RedirectResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        try {
            $this->accounts->setBranchActive($companyBranch, (bool) $active, $this->portal->user());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('status', __($companyBranch->active ? 'accounts.flash.branch_activated' : 'accounts.flash.branch_deactivated', ['name' => $companyBranch->name]));
    }

    private function form(ClientBranch $branch): View
    {
        $client = $this->portal->user()->client;
        $subscription = $client->subscription;

        return view('portal.branches.form', [
            'branch' => $branch,
            'subscription' => $subscription,
            'branchCost' => $subscription ? $this->pricing->additionalBranchCost($subscription, $client->branches()->active()->count()) : null,
        ]);
    }
}
