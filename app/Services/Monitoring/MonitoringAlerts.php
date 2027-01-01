<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\ClientStatus;
use App\Enums\MonitoringTaskState;
use App\Enums\PlanModule;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\MonitoringReading;
use App\Services\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The 15-minute run (`safora:monitoring:alerts`): late readings of a round go to the quality officer
 * (after the branch's grace minutes), then the managers (twice that), then the owners (3 hours); a product
 * on hold for a day reminds the officers and managers; a period ended without the chosen sign-off reminds
 * the managers (from 09:00). Each alert is sent once (monitoring_alerts).
 */
class MonitoringAlerts
{
    public const int OWNER_AFTER_MINUTES = 180;

    /** Readings not taken are chased for this long after their time. */
    public const int ESCALATION_WINDOW_MINUTES = 360;

    public function __construct(
        private readonly MonitoringBoard $board,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return int alerts sent
     */
    public function run(): int
    {
        $sent = 0;
        $branches = ClientBranch::query()
            ->where('active', true)
            ->whereHas('client', fn ($query) => $query->where('status', ClientStatus::Active))
            ->with('client.subscription.plan')
            ->get();

        foreach ($branches as $branch) {
            if (! ($branch->client->subscription?->plan?->hasModule(PlanModule::Ccp) ?? false)) {
                continue;
            }

            $sent += $this->late($branch) + $this->holds($branch) + $this->approvals($branch);
        }

        return $sent;
    }

    private function late(ClientBranch $branch): int
    {
        $now = MonitoringBoard::now();
        $grace = $this->board->lateMinutes($branch);
        $late = collect($this->board->tasks($branch, MonitoringBoard::today(), $now))
            // Missed ones still count (a reading turns "missed" when the next round opens), for a few hours only.
            ->filter(fn (MonitoringTask $task): bool => in_array($task->state, [MonitoringTaskState::Late, MonitoringTaskState::Missed], true)
                && $task->slot->greaterThanOrEqualTo($now->subMinutes(self::ESCALATION_WINDOW_MINUTES)))
            ->groupBy(fn (MonitoringTask $task): string => $task->slot->format('Y-m-d H:i'));
        $sent = 0;

        foreach ($late as $slot => $tasks) {
            $time = $tasks->first()->slot;
            $stages = [1 => $grace, 2 => 2 * $grace, 3 => max(2 * $grace, self::OWNER_AFTER_MINUTES)];

            foreach ($stages as $stage => $after) {
                if ($now->lessThan($time->addMinutes($after)) || ! $this->claim($branch, 'late', $slot, $stage)) {
                    continue;
                }

                $recipients = match ($stage) {
                    1 => $this->officersFor($branch, $tasks->map(fn (MonitoringTask $task): ?int => $task->point->officerId)->filter()->unique()->all()),
                    2 => $this->notifier->monitoringManagers($branch),
                    default => $this->notifier->companyOwners($branch),
                };

                $this->notifier->monitoringLate($branch, $recipients, $tasks->count(), $time->format('H:i'), $stage);
                $sent++;
            }
        }

        return $sent;
    }

    private function holds(ClientBranch $branch): int
    {
        $sent = 0;
        $readings = MonitoringReading::query()->onHold()
            ->where('branch_id', $branch->id)
            ->where('recorded_at', '<=', now()->subDay())
            ->with(['product', 'branch'])
            ->get();

        foreach ($readings as $reading) {
            if (! $this->claim($branch, 'hold', (string) $reading->id, 1)) {
                continue;
            }

            $this->notifier->monitoringHoldOpen($reading, $this->officersFor($branch, [])->merge($this->notifier->monitoringManagers($branch))->unique('id')->values());
            $sent++;
        }

        return $sent;
    }

    private function approvals(ClientBranch $branch): int
    {
        if (MonitoringBoard::now()->hour < 9) {
            return 0;
        }

        $sent = 0;
        $today = MonitoringBoard::today();

        foreach ($this->board->pendingPeriods($branch) as $period) {
            if (! $period['ends']->lessThan($today)) {
                continue;
            }

            $ref = $period['starts']->toDateString().'|'.$period['ends']->toDateString();

            if (! $this->claim($branch, 'approval', $ref, 1)) {
                continue;
            }

            $label = $period['starts']->isSameDay($period['ends']) ? $period['starts']->toDateString() : $period['starts']->toDateString().' – '.$period['ends']->toDateString();
            $this->notifier->monitoringApprovalDue($branch, $label);
            $sent++;
        }

        return $sent;
    }

    /**
     * The points' own officers, else the branch's officer, else everyone who records in the branch.
     *
     * @param  list<int>  $ids
     * @return Collection<int, ClientUser>
     */
    private function officersFor(ClientBranch $branch, array $ids): Collection
    {
        $officers = $this->board->officers($branch);
        $chosen = $officers->whereIn('id', $ids ?: array_filter([$branch->monitoring_officer_id]));

        if ($chosen->isNotEmpty()) {
            return $chosen->values()->toBase();
        }

        // Owners may record too, but they hear about it at the last stage unless nobody else records.
        $members = $officers->reject(fn (ClientUser $user): bool => $user->isOwner());

        return ($members->isNotEmpty() ? $members : $officers)->values()->toBase();
    }

    /**
     * Records the alert; false when it was already sent.
     */
    private function claim(ClientBranch $branch, string $kind, string $ref, int $stage): bool
    {
        return DB::table('monitoring_alerts')->insertOrIgnore([
            'branch_id' => $branch->id,
            'kind' => $kind,
            'ref' => $ref,
            'stage' => $stage,
            'sent_at' => now(),
        ]) === 1;
    }
}
