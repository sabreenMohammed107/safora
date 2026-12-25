<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out agents whose account was deactivated, including sessions opened before the change.
 */
class EnsureAgentIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user('agent')?->canSignIn() === false) {
            Auth::guard('agent')->logout();

            return redirect()->route('agent.login')->withErrors(['email' => __('agents.auth.inactive')]);
        }

        return $next($request);
    }
}
