<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal\Concerns;

use App\Models\ClientBranch;
use App\Models\MonitoringReading;
use App\Services\PortalSession;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The monitoring screens work on one open branch; "all branches" only compares them (read-only) on the
 * main screen, so the others send the owner back there to pick a branch.
 */
trait WorksOnMonitoring
{
    protected function monitoringBranch(PortalSession $portal): ClientBranch
    {
        return $portal->currentBranch() ?? throw new HttpResponseException(
            redirect()->route('portal.monitoring.index')->with('error', __('monitoring.choose_branch')),
        );
    }

    /**
     * 404 unless the reading belongs to the open branch.
     */
    protected function ensureReadingInBranch(MonitoringReading $reading, ClientBranch $branch): void
    {
        abort_unless((int) $reading->branch_id === (int) $branch->id, 404);
    }
}
