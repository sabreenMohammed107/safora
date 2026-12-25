<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Client;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agent routes only open the signed-in agent's own clients; anyone else's is a 404.
 */
class EnsureAgentOwnsClient
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $client = $request->route('client');

        abort_if($client instanceof Client && $client->agent_id !== $request->user('agent')?->agencyId(), 404);

        return $next($request);
    }
}
