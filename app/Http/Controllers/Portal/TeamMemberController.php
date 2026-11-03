<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ClientUserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\TeamMemberRequest;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Services\ClientAccountService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Company accounts managed from the portal. Accounts are deactivated, never deleted,
 * so records stay attributable.
 */
class TeamMemberController extends Controller
{
    public function __construct(
        private readonly PortalSession $portal,
        private readonly ClientAccountService $accounts,
    ) {}

    public function create(): View
    {
        Gate::authorize('create', ClientUser::class);

        return $this->form(new ClientUser(['role' => ClientUserRole::Member, 'active' => true]));
    }

    public function store(TeamMemberRequest $request): RedirectResponse
    {
        Gate::authorize('create', ClientUser::class);

        $member = $this->accounts->createUser($this->portal->user()->client, $request->memberData(), $this->portal->user());

        return redirect()->route('portal.team.index')->with('status', __('portal.team.flash.member_created', ['name' => $member->name]));
    }

    public function edit(ClientUser $teamMember): View
    {
        Gate::authorize('update', $teamMember);

        return $this->form($teamMember);
    }

    public function update(TeamMemberRequest $request, ClientUser $teamMember): RedirectResponse
    {
        Gate::authorize('update', $teamMember);

        $this->accounts->updateUser($teamMember, $request->memberData(), $this->portal->user());

        // Keeps this session valid after changing one's own password (auth.session re-reads this instance).
        $request->user('client')->refresh();

        return redirect()->route('portal.team.index')->with('status', __('portal.team.flash.member_updated', ['name' => $teamMember->name]));
    }

    public function updateStatus(Request $request, ClientUser $teamMember): RedirectResponse
    {
        Gate::authorize('manageAccess', $teamMember);

        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        try {
            $this->accounts->setUserActive($teamMember, (bool) $active, $this->portal->user());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('status', __($teamMember->active ? 'accounts.flash.user_activated' : 'accounts.flash.user_deactivated', ['name' => $teamMember->name]));
    }

    /**
     * Issues a temporary password (shown once) for a member who cannot sign in.
     */
    public function resetPassword(ClientUser $teamMember): RedirectResponse
    {
        Gate::authorize('manageAccess', $teamMember);

        $password = $this->accounts->resetPassword($teamMember, $this->portal->user());

        return back()
            ->with('status', __('accounts.flash.password_reset', ['name' => $teamMember->name]))
            ->with('credentials', [
                'name' => $teamMember->name,
                'email' => $teamMember->email,
                'password' => $password,
                'login_url' => route('portal.login'),
                'company' => $teamMember->client->company,
            ]);
    }

    private function form(ClientUser $member): View
    {
        $client = $this->portal->user()->client;

        return view('portal.team.member-form', [
            'member' => $member,
            'branches' => $client->branches()->orderBy('code')->get(),
            'roles' => ClientRole::sortForDisplay($client->roles()->get()->filter(fn (ClientRole $role): bool => Gate::allows('assign', $role))),
            'canAppointOwner' => Gate::allows('appointOwner', ClientUser::class),
        ]);
    }
}
