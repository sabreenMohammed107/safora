<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal\Concerns;

use App\Models\ClientBranch;
use App\Services\PortalSession;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Screens that read or write branch records need one branch open; the owner's "all branches" view is
 * for viewing and comparing only (02_CLIENT_PORTAL.md), so it is sent back to pick a branch. JSON
 * requests (the workspace grid) get a 409 with the same message instead of a redirect.
 */
trait RequiresBranch
{
    protected function requireBranch(PortalSession $portal): ClientBranch
    {
        return $portal->currentBranch() ?? throw new HttpResponseException(
            request()->expectsJson()
                ? response()->json(['message' => __('prp.choose_branch')], 409)
                : redirect()->route('portal.prp.index')->with('error', __('prp.choose_branch')),
        );
    }
}
