<?php

declare(strict_types=1);

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The agent's home: client counts by status, the referral link and the latest clients.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $agent = $request->user('agent');
        $agency = $agent->agency();

        return view('agent.dashboard', [
            'agent' => $agent,
            'counts' => $agency->clientCounts(),
            'latest' => $agency->clients()->with(['category', 'subscription.plan'])->latest('registered_at')->limit(8)->get(),
        ]);
    }
}
