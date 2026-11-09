<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\HaccpTeamRole;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Http\Requests\Portal\HaccpTeamMemberRequest;
use App\Models\ClientBranch;
use App\Models\HaccpTeamMember;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The open branch's HACCP team: members (optionally linked to portal accounts), one leader, backups and
 * training expiry. The `haccpTeamMember` binding is company-scoped; another branch's member is a 404.
 */
class HaccpTeamMemberController extends Controller
{
    use RequiresBranch;

    public function __construct(private readonly PortalSession $portal) {}

    public function index(): View
    {
        $branch = $this->requireBranch($this->portal);

        $members = HaccpTeamMember::query()
            ->where('branch_id', $branch->id)
            ->with(['user', 'backup'])
            ->get()
            ->sortBy(fn (HaccpTeamMember $member): string => array_search($member->role, HaccpTeamRole::cases(), true).'|'.$member->name)
            ->values();

        return view('portal.haccp-team.index', [
            'branch' => $branch,
            'members' => $members,
            'hasLeader' => $members->contains(fn (HaccpTeamMember $member): bool => $member->isLeader()),
            'expired' => $members->filter(fn (HaccpTeamMember $member): bool => $member->trainingExpired())->count(),
        ]);
    }

    public function create(): View
    {
        return $this->form($this->requireBranch($this->portal), new HaccpTeamMember(['role' => HaccpTeamRole::Quality]));
    }

    public function store(HaccpTeamMemberRequest $request): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);

        $member = HaccpTeamMember::create([...$request->memberData(), 'client_id' => $branch->client_id, 'branch_id' => $branch->id]);

        return redirect()->route('portal.haccp-team.index')->with('status', __('team.flash.created', ['name' => $member->name]));
    }

    public function edit(HaccpTeamMember $haccpTeamMember): View
    {
        $branch = $this->requireBranch($this->portal);
        $this->ensureInBranch($haccpTeamMember, $branch);

        return $this->form($branch, $haccpTeamMember);
    }

    public function update(HaccpTeamMemberRequest $request, HaccpTeamMember $haccpTeamMember): RedirectResponse
    {
        $this->ensureInBranch($haccpTeamMember, $this->requireBranch($this->portal));

        $haccpTeamMember->update($request->memberData());

        return redirect()->route('portal.haccp-team.index')->with('status', __('team.flash.saved', ['name' => $haccpTeamMember->name]));
    }

    public function destroy(HaccpTeamMember $haccpTeamMember): RedirectResponse
    {
        $this->ensureInBranch($haccpTeamMember, $this->requireBranch($this->portal));

        $haccpTeamMember->delete();

        return redirect()->route('portal.haccp-team.index')->with('status', __('team.flash.deleted', ['name' => $haccpTeamMember->name]));
    }

    private function form(ClientBranch $branch, HaccpTeamMember $member): View
    {
        return view('portal.haccp-team.form', [
            'branch' => $branch,
            'member' => $member,
            'accounts' => $this->portal->user()->client->users()->where('active', true)->orderBy('name')->get(),
            'backups' => HaccpTeamMember::query()->where('branch_id', $branch->id)->whereKeyNot($member->id)->orderBy('name')->get(),
        ]);
    }

    private function ensureInBranch(HaccpTeamMember $member, ClientBranch $branch): void
    {
        abort_unless((int) $member->branch_id === (int) $branch->id, 404);
    }
}
