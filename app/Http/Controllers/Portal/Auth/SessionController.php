<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\ClientUser;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function create(): View
    {
        return view('portal.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        /** @var ClientUser $user */
        $user = $request->authenticate('client');

        $request->session()->regenerate();
        PortalSession::forget($request->session());
        SetLocale::syncAtLogin($request->session(), $user);
        $user->forceFill(['last_login_at' => now()])->save();

        $user->client->logActivity('portal_login', ['email' => $user->email], $user);

        return redirect()->to($request->intendedUrlWithin('portal', route('portal.home')));
    }

    /**
     * Signs the client user out. When an admin or agent opened the portal, their own session is kept and
     * they return to the client's page in their area.
     */
    public function destroy(Request $request, PortalSession $portal): RedirectResponse
    {
        $impersonated = $portal->isImpersonated();
        $byAgent = $portal->isAgentVisit();
        $clientId = $request->user('client')?->client_id;

        Auth::guard('client')->logout();
        PortalSession::forget($request->session());

        if ($impersonated && $clientId !== null) {
            return $byAgent
                ? redirect()->route('agent.clients.show', $clientId)
                : redirect()->route('admin.clients.show', $clientId);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login')->with('status', __('portal.auth.signed_out'));
    }
}
