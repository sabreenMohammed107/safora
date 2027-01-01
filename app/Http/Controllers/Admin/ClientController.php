<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\BillingCycle;
use App\Enums\ClientSource;
use App\Enums\ClientStatus;
use App\Enums\PlanModule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreClientRequest;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientUser;
use App\Models\Plan;
use App\Models\SectorCategory;
use App\Services\ClientRegistrationService;
use App\Services\ClientSectorService;
use App\Services\Employees\EmployeeRegister;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\PricingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly ClientSectorService $sectors,
    ) {}

    public function index(Request $request): View
    {
        $status = ClientStatus::tryFrom($request->string('status')->value());
        $search = $request->string('q')->trim()->value();
        $categoryId = $request->integer('category') ?: null;
        $source = ClientSource::tryFrom($request->string('source')->value());
        $agentId = $request->integer('agent') ?: null;

        $clients = Client::query()
            ->with(['category', 'subscription.plan', 'agent:id,code,name,name_en'])
            ->withCount(['branches as active_branches_count' => fn (Builder $query) => $query->where('active', true)])
            ->withCount('documents')
            ->when($status, fn (Builder $query) => $query->withStatus($status))
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($categoryId, fn (Builder $query) => $query->where('sector_category_id', $categoryId))
            ->when($source, fn (Builder $query) => $query->where('source', $source))
            ->when($agentId, fn (Builder $query) => $query->where('agent_id', $agentId))
            ->orderByRaw('case status when ? then 0 when ? then 1 when ? then 2 else 3 end', [
                ClientStatus::Pending->value, ClientStatus::Active->value, ClientStatus::Suspended->value,
            ])
            ->latest('registered_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.clients.index', [
            'clients' => $clients,
            'status' => $status,
            'search' => $search,
            'categoryId' => $categoryId,
            'source' => $source,
            'agentId' => $agentId,
            'agents' => Agent::query()->main()->orderBy('name')->get(['id', 'code', 'name', 'name_en']),
            'categories' => SectorCategory::query()->orderBy('code')->get(),
            'statusCounts' => Client::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'pricing' => $this->pricing,
        ]);
    }

    /**
     * The registration form, filled in by an admin on the client's behalf.
     */
    public function create(): View
    {
        return view('admin.clients.create', [
            'categories' => SectorCategory::query()->active()->orderBy('code')->get(),
            'agents' => Agent::query()->main()->active()->orderBy('name')->get(['id', 'code', 'name', 'name_en']),
        ]);
    }

    /**
     * Adds the client as "pending" (source: admin) so it goes through the usual review. When no password
     * is typed one is generated; either way the owner must change it at first sign-in and it is shown once.
     */
    public function store(StoreClientRequest $request, ClientRegistrationService $registration): RedirectResponse
    {
        $password = $request->newPassword() ?? ClientUser::generatePassword();

        $client = $registration->createByAdmin(
            $request->companyData(),
            $password,
            $request->user('admin'),
            $request->documents(),
            $request->agent(),
        );

        return redirect()
            ->route('admin.clients.show', $client)
            ->with('status', __('admin.clients.flash.created', ['company' => $client->company, 'code' => $client->code]))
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
            'category.sectors',
            'agent',
            'requestedPlan',
            'extraSectors',
            'subscription.plan',
            'branches' => fn ($query) => $query->withCount(['users', 'products', 'productPlans'])->orderBy('code'),
            'users' => fn ($query) => $query->with(['branch', 'clientRole'])->orderBy('role')->orderBy('name'),
            'documents',
        ]);

        // A plain "latest 30" query reads the (client_id, created_at) index; an eager-load limit() would
        // rank every log of the client with a window function, which grows with the log.
        $client->setRelation('activityLogs', $client->activityLogs()->with('actor')->limit(30)->get()->each->setRelation('client', $client));

        $activeBranches = $client->branches->where('active', true)->count();

        return view('admin.clients.show', [
            'client' => $client,
            'activeBranches' => $activeBranches,
            'quote' => $client->subscription ? $this->pricing->quoteSubscription($client->subscription, $activeBranches) : null,
            'plans' => Plan::query()->active()->orderBy('price_monthly')->get(),
            'cycles' => BillingCycle::cases(),
            'allowedSectorCount' => $client->allowedSectors()->count(),
            'grantableSectors' => $this->sectors->grantable($client),
            'clientProductCount' => $this->sectors->productCount($client),
            'employeeOverview' => app(EmployeeRegister::class)->branchOverview($client),
            'monitoringOverview' => $client->subscription?->plan?->hasModule(PlanModule::Ccp) ? app(MonitoringBoard::class)->overview($client) : null,
        ]);
    }
}
