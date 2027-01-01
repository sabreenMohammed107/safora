<?php

declare(strict_types=1);

namespace App\Http\Controllers\Agent;

use App\Enums\BillingCycle;
use App\Enums\ClientStatus;
use App\Enums\PlanModule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agent\StoreClientRequest;
use App\Models\Client;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\SectorCategory;
use App\Services\ClientRegistrationService;
use App\Services\Employees\EmployeeRegister;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\PricingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The agent's own clients: list, add (pending, with the requested plan) and follow. Approval, rejection,
 * suspension and plan changes stay with SAFORA admins. Other agents' clients are 404 (agent.client).
 */
class ClientController extends Controller
{
    public function __construct(private readonly PricingService $pricing) {}

    public function index(Request $request): View
    {
        $agent = $request->user('agent')->agency();
        $status = ClientStatus::tryFrom($request->string('status')->value());
        $search = $request->string('q')->trim()->value();

        $clients = $agent->clients()
            ->with(['category', 'subscription.plan', 'requestedPlan'])
            ->withCount(['branches as active_branches_count' => fn (Builder $query) => $query->where('active', true)])
            ->when($status, fn (Builder $query) => $query->withStatus($status))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->latest('registered_at')
            ->paginate(20)
            ->withQueryString();

        return view('agent.clients.index', [
            'clients' => $clients,
            'expiredCertificates' => app(EmployeeRegister::class)->expiredCertificateCounts($clients->pluck('id')->all()),
            'monitoring' => app(MonitoringBoard::class)->clientActivity($clients->pluck('id')->all()),
            'status' => $status,
            'search' => $search,
            'counts' => $agent->clientCounts(),
        ]);
    }

    public function create(): View
    {
        return view('agent.clients.create', [
            'categories' => SectorCategory::query()->active()->orderBy('code')->get(),
            'plans' => Plan::query()->active()->orderBy('price_monthly')->get(),
            'cycles' => BillingCycle::cases(),
        ]);
    }

    public function store(StoreClientRequest $request, ClientRegistrationService $registration): RedirectResponse
    {
        $password = $request->newPassword() ?? ClientUser::generatePassword();

        $client = $registration->createByAgent(
            $request->companyData(),
            $password,
            $request->user('agent'),
            $request->plan(),
            $request->cycle(),
            $request->documents(),
        );

        return redirect()
            ->route('agent.clients.show', $client)
            ->with('status', __('agents.flash.client_created', ['company' => $client->company, 'code' => $client->code]))
            ->with('credentials', [
                'name' => $client->contact_name,
                'company' => $client->company,
                'email' => $client->email,
                'password' => $password,
                'login_url' => route('portal.login'),
            ]);
    }

    public function show(Client $client): View
    {
        $client->load([
            'category',
            'requestedPlan',
            'subscription.plan',
            'branches' => fn ($query) => $query->withCount('users')->orderBy('code'),
            'users' => fn ($query) => $query->with(['branch', 'clientRole'])->orderBy('role')->orderBy('name'),
            'documents',
        ]);

        $activeBranches = $client->branches->where('active', true)->count();

        return view('agent.clients.show', [
            'client' => $client,
            'quote' => $client->subscription ? $this->pricing->quoteSubscription($client->subscription, $activeBranches) : null,
            'employeeOverview' => app(EmployeeRegister::class)->branchOverview($client),
            'monitoringOverview' => $client->subscription?->plan?->hasModule(PlanModule::Ccp) ? app(MonitoringBoard::class)->overview($client) : null,
        ]);
    }
}
