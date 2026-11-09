<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal\Concerns;

use App\Models\HaccpPlan;
use App\Models\HazardAnalysis;
use App\Services\PortalSession;

/**
 * A plan screen acting on one hazard: the plan must be the open branch's, and the hazard must belong to
 * the analysis of the plan's product in that branch — otherwise 404.
 */
trait EnsuresPlanRow
{
    use RequiresBranch;

    protected function ensurePlanRow(PortalSession $portal, HaccpPlan $plan, HazardAnalysis $row): void
    {
        $branch = $this->requireBranch($portal);

        abort_unless((int) $plan->branch_id === (int) $branch->id, 404);
        abort_unless((int) $row->branch_id === (int) $branch->id && (int) $row->flow->product_id === (int) $plan->product_id, 404);
    }
}
