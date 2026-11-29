<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientUser;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Log in as client": opens the company's portal as the admin, through the admin's own hidden support
 * account in that company (owner-level access), while the admin stays signed in to the console. Everything
 * done there is attributed to the admin, never to the company's users.
 */
class ImpersonationController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        $admin = $request->user('admin');

        Auth::guard('client')->login(ClientUser::supportAccountFor($client, $admin));

        PortalSession::forget($request->session());
        $request->session()->put(PortalSession::IMPERSONATOR_KEY, $admin->getKey());

        $client->logActivity('impersonated', ['name' => $admin->name], $admin);

        return redirect()->route('portal.home');
    }
}
