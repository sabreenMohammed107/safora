<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Agent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * An agent's referral link (/r/{code}): remembers the agent for this visitor and opens the public
 * registration form, so the new client is linked to that agent. Unknown or inactive codes just open the form.
 */
class ReferralController extends Controller
{
    public const string SESSION_KEY = 'referral.agent_id';

    public function __invoke(Request $request, string $referralCode): RedirectResponse
    {
        $agent = Agent::query()->active()->where('referral_code', mb_strtolower($referralCode))->first();

        if ($agent !== null) {
            $request->session()->put(self::SESSION_KEY, $agent->getKey());
        }

        return redirect()->route('portal.register');
    }

    /**
     * The active agent this visitor came through, if any.
     */
    public static function referringAgent(Request $request): ?Agent
    {
        $agentId = $request->session()->get(self::SESSION_KEY);

        return is_numeric($agentId) ? Agent::query()->active()->find((int) $agentId) : null;
    }
}
