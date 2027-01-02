<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ClientStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AgentRequest;
use App\Models\Agent;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Agents (`can:agents.manage`): created here with a temporary password shown once and a referral link.
 * Agents are deactivated, never deleted, so their clients stay attributable.
 */
class AgentController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->value();

        $agents = Agent::query()
            ->main()
            ->withCount([
                'clients',
                'clients as pending_clients_count' => fn (Builder $query) => $query->where('status', ClientStatus::Pending),
                'clients as active_clients_count' => fn (Builder $query) => $query->where('status', ClientStatus::Active),
            ])
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->orderByDesc('active')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.agents.index', ['agents' => $agents, 'search' => $search]);
    }

    public function create(): View
    {
        return view('admin.agents.form', ['agent' => new Agent]);
    }

    public function store(AgentRequest $request): RedirectResponse
    {
        $password = $request->newPassword() ?? Agent::generatePassword();

        $agent = new Agent($request->agentData());
        $agent->assignTemporaryPassword($password)->save();

        return redirect()->route('admin.agents.show', $agent)
            ->with('status', __('agents.flash.created', ['name' => $agent->name]))
            ->with('credentials', $this->credentials($agent, $password));
    }

    public function show(Agent $agent): View|RedirectResponse
    {
        if (! $agent->isMain()) {
            return redirect()->route('admin.agents.show', $agent->parent_id);
        }

        return view('admin.agents.show', [
            'agent' => $agent,
            'counts' => $agent->clientCounts(),
            'clients' => $agent->clients()->with(['category', 'subscription.plan'])->latest('registered_at')->limit(50)->get(),
            'members' => $agent->members()->orderByDesc('active')->orderBy('name')->get(),
        ]);
    }

    public function edit(Agent $agent): View
    {
        return view('admin.agents.form', ['agent' => $agent]);
    }

    public function update(AgentRequest $request, Agent $agent): RedirectResponse
    {
        $password = $request->newPassword();

        $agent->fill($request->agentData());

        if ($password !== null) {
            $agent->assignTemporaryPassword($password);
        }

        $agent->save();

        return redirect()->route('admin.agents.show', $agent)
            ->with('status', __('agents.flash.updated', ['name' => $agent->name]))
            ->with('credentials', $password !== null ? $this->credentials($agent, $password) : null);
    }

    public function updateStatus(Request $request, Agent $agent): RedirectResponse
    {
        $agent->forceFill(['active' => (bool) $request->validate(['active' => ['required', 'boolean']])['active']])->save();

        return back()->with('status', __($agent->active ? 'agents.flash.activated' : 'agents.flash.deactivated', ['name' => $agent->name]));
    }

    /**
     * The agent's current password, null when it is not known yet (config safora.show_passwords only).
     */
    public function showPassword(Agent $agent, AuditLogger $audit): JsonResponse
    {
        abort_unless(config('safora.show_passwords'), 404);
        $audit->record('password_viewed', $agent);

        return response()->json(['password' => $agent->readablePassword()])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Issues a new temporary password (shown once).
     */
    public function resetPassword(Agent $agent): RedirectResponse
    {
        $password = Agent::generatePassword();
        $agent->assignTemporaryPassword($password)->save();

        return back()
            ->with('status', __('accounts.flash.password_reset', ['name' => $agent->name]))
            ->with('credentials', $this->credentials($agent, $password));
    }

    /**
     * @return array{name: string, email: string, password: string, login_url: string, company: string}
     */
    private function credentials(Agent $agent, string $password): array
    {
        return [
            'name' => $agent->name,
            'email' => $agent->email,
            'password' => $password,
            'login_url' => route('agent.login'),
            'company' => 'SAFORA',
        ];
    }
}
