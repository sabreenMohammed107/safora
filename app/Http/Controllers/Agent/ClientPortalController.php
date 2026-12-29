<?php

declare(strict_types=1);

namespace App\Http\Controllers\Agent;

use App\Enums\ClientStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientUser;
use App\Services\PortalSession;
use App\Services\Translation\NameText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Open the client's portal" for an agent, the same way an admin does: the agent's own hidden support
 * account in that company (owner-level access) signs in on the client guard while the agent stays signed
 * in to the agent area. Everything done there is attributed to the agent. Only the agent's own, active
 * clients (agent.client middleware + status check).
 */
class ClientPortalController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        if ($client->status !== ClientStatus::Active) {
            return back()->with('error', __('agents.portal.not_active'));
        }

        $agent = $request->user('agent');

        Auth::guard('client')->login(ClientUser::supportAccountFor($client, $agent));
        PortalSession::startVisit($request->session(), $agent);

        $client->logActivity('agent_opened_portal', ['name' => NameText::of($agent)], $agent);

        return redirect()->route('portal.home');
    }
}
