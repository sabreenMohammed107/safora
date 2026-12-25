<?php

declare(strict_types=1);

namespace App\Http\Controllers\Agent\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocale;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Agent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Agent sign-in at /agent/login (guard "agent"). Deactivated agents cannot sign in.
 */
class SessionController extends Controller
{
    public function create(): View
    {
        return view('agent.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        /** @var Agent $agent */
        $agent = $request->authenticate('agent');

        if (! $agent->canSignIn()) {
            Auth::guard('agent')->logout();

            throw ValidationException::withMessages(['email' => __('agents.auth.inactive')]);
        }

        $request->session()->regenerate();
        SetLocale::syncAtLogin($request->session(), $agent);
        $agent->forceFill(['last_login_at' => now()])->save();

        return redirect()->to($request->intendedUrlWithin('agent', route('agent.dashboard')));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('agent')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('agent.login');
    }
}
