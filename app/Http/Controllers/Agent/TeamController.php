<?php

declare(strict_types=1);

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Agent\AgentMemberRequest;
use App\Models\Agent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «فريقي»: the main agent account adds team members (their own sign-in, same clients) and turns them
 * off or issues a new temporary password. Members are deactivated, never deleted.
 */
class TeamController extends Controller
{
    public function index(Request $request): View
    {
        $agent = $request->user('agent');

        return view('agent.team.index', [
            'agent' => $agent,
            'members' => $agent->members()->orderByDesc('active')->orderBy('name')->get(),
        ]);
    }

    public function store(AgentMemberRequest $request): RedirectResponse
    {
        $agency = $request->user('agent');
        $password = Agent::generatePassword();

        $member = new Agent([...$request->memberData(), 'city' => $agency->typed('city'), 'city_en' => $agency->city_en, 'active' => true]);
        $member->parent()->associate($agency);
        $member->assignTemporaryPassword($password)->save();

        return redirect()->route('agent.team.index')
            ->with('status', __('agents.team.flash.created', ['name' => $member->name]))
            ->with('credentials', $this->credentials($member, $password, $agency));
    }

    public function updateStatus(Request $request, Agent $member): RedirectResponse
    {
        $this->ensureMember($request, $member);
        $member->forceFill(['active' => (bool) $request->validate(['active' => ['required', 'boolean']])['active']])->save();

        return back()->with('status', __($member->active ? 'agents.flash.activated' : 'agents.flash.deactivated', ['name' => $member->name]));
    }

    public function resetPassword(Request $request, Agent $member): RedirectResponse
    {
        $this->ensureMember($request, $member);
        $password = Agent::generatePassword();
        $member->assignTemporaryPassword($password)->save();

        return back()
            ->with('status', __('accounts.flash.password_reset', ['name' => $member->name]))
            ->with('credentials', $this->credentials($member, $password, $request->user('agent')));
    }

    private function ensureMember(Request $request, Agent $member): void
    {
        abort_unless($member->parent_id === $request->user('agent')->getKey(), 404);
    }

    /**
     * @return array{name: string, email: string, password: string, login_url: string, company: string}
     */
    private function credentials(Agent $member, string $password, Agent $agency): array
    {
        return [
            'name' => $member->name,
            'email' => $member->email,
            'password' => $password,
            'login_url' => route('agent.login'),
            'company' => $agency->name,
        ];
    }
}
