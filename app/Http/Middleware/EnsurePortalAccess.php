<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\PortalBlock;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientUser;
use App\Services\PortalSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends signed-in client users to the "blocked" screen while their company or account
 * cannot use the portal, otherwise resolves their branch selection for the request.
 */
class EnsurePortalAccess
{
    public function __construct(private readonly PortalSession $portal) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('client');

        if ($user->agent_id !== null && ! $this->agentMayStay($user)) {
            Auth::guard('client')->logout();
            PortalSession::forget($request->session());

            return redirect()->route('agent.login');
        }

        $block = $user->portalBlock($this->portal->isImpersonated());

        if ($block !== null) {
            return redirect()->route($block === PortalBlock::Unpaid ? 'portal.payment' : 'portal.blocked');
        }

        $this->portal->start($user);

        View::share('portal', $this->portal);

        return $next($request);
    }

    /**
     * An agent's support account works only while that agent is signed in, active and still has the client.
     */
    private function agentMayStay(ClientUser $user): bool
    {
        $agent = Auth::guard('agent')->user();

        return $agent instanceof Agent && $agent->getKey() === $user->agent_id && $agent->active
            && Client::query()->whereKey($user->client_id)->value('agent_id') === $agent->agencyId();
    }
}
