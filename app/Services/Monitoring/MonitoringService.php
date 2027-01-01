<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\MonitoringApproval as ApprovalMode;
use App\Enums\MonitoringFrequency;
use App\Enums\ProductDisposition;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\MonitoringApproval;
use App\Models\MonitoringPoint;
use App\Models\MonitoringReading;
use App\Services\Notifier;
use App\Services\Translation\NameText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes of the daily monitoring: a round of readings by the quality officer (judged against the branch
 * plan's limit, a deviation needs the immediate action and the product decision), releasing a held
 * product, corrections with a reason, the manager's note, the sign-off, and the monitoring settings.
 */
class MonitoringService
{
    public function __construct(
        private readonly MonitoringBoard $board,
        private readonly Notifier $notifier,
    ) {}

    /**
     * Saves the filled rows of a round; rows left empty are skipped.
     *
     * @param  array<string, array<string, mixed>>  $entries  by point key
     * @return list<MonitoringReading>
     */
    public function recordRound(ClientBranch $branch, ClientUser $user, array $entries): array
    {
        $points = $this->board->points($branch)->keyBy('key');
        $employees = Employee::query()->where('branch_id', $branch->id)->where('active', true)->pluck('id')->all();
        $rows = [];
        $errors = [];

        foreach ($entries as $key => $entry) {
            $value = self::number($entry['value'] ?? null);
            $time = self::number($entry['time_value'] ?? null);
            $conforms = isset($entry['conforms']) && $entry['conforms'] !== '' ? (bool) (int) $entry['conforms'] : null;

            if ($value === null && $time === null && $conforms === null) {
                continue;
            }

            $point = $points->get((string) $key);

            if ($point === null) {
                $errors["entries.$key.value"] = __('monitoring.errors.unknown_point');

                continue;
            }

            if (($missing = MonitoringEvaluator::missing($point->limit, $value, $time, $conforms)) !== null) {
                $errors["entries.$key.$missing"] = __('monitoring.errors.missing_'.$missing);

                continue;
            }

            $within = MonitoringEvaluator::within($point->limit, $value, $time, $conforms);
            $action = trim((string) ($entry['immediate_action'] ?? ''));
            $disposition = ProductDisposition::tryFrom((string) ($entry['disposition'] ?? ''));

            if (! $within && $action === '') {
                $errors["entries.$key.immediate_action"] = __('monitoring.errors.action_required');
            }

            if (! $within && $disposition === null) {
                $errors["entries.$key.disposition"] = __('monitoring.errors.disposition_required');
            }

            $employee = isset($entry['employee_id']) && in_array((int) $entry['employee_id'], $employees, true) ? (int) $entry['employee_id'] : null;

            $rows[] = [
                'point' => $point,
                'value' => $value,
                'time_value' => $time,
                'conforms' => MonitoringEvaluator::isNumeric($point->limit) ? null : $conforms,
                'within_limit' => $within,
                'batch' => self::text($entry['batch'] ?? null, 64),
                'note' => self::text($entry['note'] ?? null, 1000),
                'employee_id' => $employee,
                'immediate_action' => $within ? null : self::text($action, 2000),
                'disposition' => $within ? null : $disposition,
                'quantity' => $within ? null : self::text($entry['quantity'] ?? null, 64),
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['entries' => __('monitoring.errors.empty_round')]);
        }

        $readings = DB::transaction(function () use ($branch, $user, $rows): array {
            Client::query()->whereKey($branch->client_id)->lockForUpdate()->first();
            $next = $this->nextNumber($branch->client_id);
            $now = now();
            $round = 'RND-'.MonitoringBoard::local($now)->format('ymd-Hi').'-'.$branch->id;
            $readings = [];

            foreach ($rows as $row) {
                /** @var MonitoringPointRow $point */
                $point = $row['point'];
                unset($row['point']);

                $readings[] = MonitoringReading::query()->create([
                    ...$row,
                    'client_id' => $branch->client_id,
                    'branch_id' => $branch->id,
                    'product_id' => $point->product->id,
                    'code' => sprintf('MR-%05d', $next++),
                    'stage_code' => $point->stageCode(),
                    'hazard_code' => $point->hazardCode(),
                    'limit_code' => $point->limit['code'] ?? null,
                    'cls' => $point->cls,
                    'limit' => MonitoringEvaluator::snapshot($point->limit ?? [], $point->stage['name']),
                    'round_code' => $round,
                    'recorded_at' => $now,
                    'recorded_by' => $user->id,
                ]);
            }

            return $readings;
        });

        $deviations = array_values(array_filter($readings, fn (MonitoringReading $reading): bool => ! $reading->within_limit));

        if ($deviations !== []) {
            $this->notifier->monitoringDeviations($branch, $deviations, $user);

            foreach ($deviations as $reading) {
                $branch->client->logActivity('monitoring_deviation', [
                    'code' => $reading->code,
                    'branch' => NameText::of($branch),
                    'product' => $reading->product->code,
                    'disposition' => $reading->disposition?->value,
                ], $user);
            }
        }

        return $readings;
    }

    /**
     * A held product is released, reworked or destroyed.
     */
    public function release(MonitoringReading $reading, ClientUser $user, ProductDisposition $decision, ?string $note): MonitoringReading
    {
        if (! $reading->isOnHold()) {
            throw ValidationException::withMessages(['decision' => __('monitoring.errors.not_on_hold')]);
        }

        if (! in_array($decision, ProductDisposition::releases(), true)) {
            throw ValidationException::withMessages(['decision' => __('monitoring.errors.disposition_required')]);
        }

        $reading->update([
            'release_disposition' => $decision,
            'release_note' => self::text($note, 1000),
            'released_by' => $user->id,
            'released_at' => now(),
        ]);

        return $reading;
    }

    /**
     * Changes a reading's values; the earlier values, the reason and who changed them are kept.
     *
     * @param  array<string, mixed>  $data  value, time_value, conforms, batch, immediate_action, disposition, quantity
     */
    public function correct(MonitoringReading $reading, ClientUser $user, array $data, string $reason): MonitoringReading
    {
        $limit = $reading->limit;
        $value = self::number($data['value'] ?? null);
        $time = self::number($data['time_value'] ?? null);
        $conforms = isset($data['conforms']) && $data['conforms'] !== '' ? (bool) (int) $data['conforms'] : null;

        if (($missing = MonitoringEvaluator::missing($limit, $value, $time, $conforms)) !== null) {
            throw ValidationException::withMessages([$missing => __('monitoring.errors.missing_'.$missing)]);
        }

        $within = MonitoringEvaluator::within($limit, $value, $time, $conforms);
        $action = self::text($data['immediate_action'] ?? null, 2000) ?? $reading->immediate_action;
        $disposition = ProductDisposition::tryFrom((string) ($data['disposition'] ?? '')) ?? $reading->disposition;

        if (! $within && ($action === null || $disposition === null)) {
            throw ValidationException::withMessages([$action === null ? 'immediate_action' : 'disposition' => __($action === null ? 'monitoring.errors.action_required' : 'monitoring.errors.disposition_required')]);
        }

        $corrections = $reading->corrections ?? [];
        $corrections[] = [
            'at' => now()->toIso8601String(),
            'by' => $user->id,
            'name' => NameText::of($user),
            'reason' => self::text($reason, 500),
            'before' => ['value' => $reading->value, 'time_value' => $reading->time_value, 'conforms' => $reading->conforms, 'within_limit' => $reading->within_limit, 'batch' => $reading->batch],
        ];

        $wasWithin = $reading->within_limit;

        $reading->update([
            'value' => $value,
            'time_value' => $time,
            'conforms' => MonitoringEvaluator::isNumeric($limit) ? null : $conforms,
            'within_limit' => $within,
            'batch' => array_key_exists('batch', $data) ? self::text($data['batch'], 64) : $reading->batch,
            'immediate_action' => $within ? $reading->immediate_action : $action,
            'disposition' => $within ? $reading->disposition : $disposition,
            'quantity' => array_key_exists('quantity', $data) && ! $within ? self::text($data['quantity'], 64) : $reading->quantity,
            'corrections' => $corrections,
        ]);

        if ($wasWithin && ! $within) {
            $this->notifier->monitoringDeviations($reading->branch, [$reading], $user);
        }

        return $reading;
    }

    /**
     * The manager's note on a reading (a deviation, usually); it never changes the officer's decision.
     */
    public function note(MonitoringReading $reading, ClientUser $user, string $note): MonitoringReading
    {
        $reading->update(['manager_note' => self::text($note, 1000), 'noted_by' => $user->id, 'noted_at' => now()]);

        return $reading;
    }

    /**
     * Signs off a period of the branch's records; they are locked from then on.
     */
    public function approve(ClientBranch $branch, ClientUser $user, CarbonImmutable $start, CarbonImmutable $end, ?string $note): MonitoringApproval
    {
        $pending = collect($this->board->pendingPeriods($branch))
            ->first(fn (array $period): bool => $period['starts']->isSameDay($start) && $period['ends']->isSameDay($end));

        if ($pending === null) {
            throw ValidationException::withMessages(['period' => __('monitoring.errors.period')]);
        }

        $approval = MonitoringApproval::query()->create([
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'period' => $start->isSameDay($end) ? ApprovalMode::Daily : ApprovalMode::Weekly,
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'summary' => $this->board->periodSummary($branch, $start, $end),
            'note' => self::text($note, 1000),
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        $branch->client->logActivity('monitoring_approved', [
            'branch' => NameText::of($branch),
            'period' => $start->isSameDay($end) ? $start->toDateString() : $start->toDateString().' – '.$end->toDateString(),
        ], $user);

        return $approval;
    }

    /**
     * The branch's rounds, grace minutes, default officer, and each point's settings.
     *
     * @param  list<string>  $rounds
     * @param  array<string, array<string, mixed>>  $points  by point key
     */
    public function saveBranchSettings(ClientBranch $branch, array $rounds, ?int $lateMinutes, ?int $officerId, array $points): void
    {
        $known = $this->board->points($branch, withInactive: true)->keyBy('key');
        $officers = $this->board->officers($branch)->pluck('id')->all();

        DB::transaction(function () use ($branch, $rounds, $lateMinutes, $officerId, $points, $known, $officers): void {
            $branch->update([
                'monitoring_rounds' => MonitoringBoard::cleanRounds($rounds) ?: null,
                'monitoring_late_minutes' => $lateMinutes,
                'monitoring_officer_id' => in_array($officerId, $officers, true) ? $officerId : null,
            ]);

            foreach ($points as $key => $settings) {
                $row = $known->get((string) $key);

                if ($row === null) {
                    continue;
                }

                // Empty = keep following SAFORA's frequency, so a later change in the library still reaches the branch.
                $frequency = MonitoringFrequency::tryFrom((string) ($settings['frequency'] ?? ''));
                $effective = $frequency ?? $row->libraryFrequency;
                $officer = isset($settings['officer_id']) && in_array((int) $settings['officer_id'], $officers, true) ? (int) $settings['officer_id'] : null;

                MonitoringPoint::query()->updateOrCreate(
                    ['branch_id' => $branch->id, 'product_id' => $row->product->id, 'stage_code' => $row->stageCode(), 'hazard_code' => $row->hazardCode()],
                    [
                        'client_id' => $branch->client_id,
                        'active' => (bool) ($settings['active'] ?? false),
                        'frequency' => $frequency,
                        'hours' => $frequency === MonitoringFrequency::Hours ? max(1, min(12, (int) ($settings['hours'] ?? 2))) : null,
                        'weekday' => $effective === MonitoringFrequency::Weekly ? max(0, min(6, (int) ($settings['weekday'] ?? 0))) : null,
                        'officer_id' => $officer,
                        'location' => self::text($settings['location'] ?? null, 100),
                        'sort' => max(0, min(999, (int) ($settings['sort'] ?? 0))),
                    ],
                );
            }
        });

        $this->board->forget($branch);
    }

    /**
     * The owner's choice: no sign-off, daily or weekly (and on which weekday).
     */
    public function saveCompanySettings(Client $client, ApprovalMode $mode, ?int $weekday): void
    {
        $client->update([
            'monitoring_approval' => $mode,
            'monitoring_approval_day' => $mode === ApprovalMode::Weekly ? max(0, min(6, (int) $weekday)) : null,
        ]);
    }

    private function nextNumber(int $clientId): int
    {
        $last = MonitoringReading::query()->where('client_id', $clientId)->orderByDesc('id')->value('code');

        return $last ? (int) substr($last, 3) + 1 : 1;
    }

    private static function number(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }

    private static function text(mixed $value, int $max): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
