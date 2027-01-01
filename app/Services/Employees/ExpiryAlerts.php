<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Enums\ClientStatus;
use App\Enums\PlanModule;
use App\Models\Client;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Services\Notifier;
use App\Services\Translation\NameText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The daily run (`safora:employees:expiry-alerts`): finds health certificates and trainings that are the
 * current ones for an active employee and expire within the alert window, and tells the branch's owners
 * and managers once per stage (the alert window, 7 days, expired). `alert_stage` keeps the last stage
 * sent, so a renewal (a new row) starts over and nothing is sent twice.
 */
class ExpiryAlerts
{
    public function __construct(
        private readonly EmployeeRegister $register,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return int certificates and trainings alerted
     */
    public function run(): int
    {
        $window = $this->register->alertDays();
        $limit = today()->addDays($window)->toDateString();

        $certificates = EmployeeHealthCertificate::query()
            ->where('expires_on', '<=', $limit)
            ->where(fn (Builder $query): Builder => $query->whereNull('alert_stage')->orWhere('alert_stage', '>', 0))
            ->whereHas('employee', fn (Builder $query): Builder => $this->eligible($query))
            ->whereNotExists(fn ($query) => $query->from('employee_health_certificates as newer')
                ->whereColumn('newer.employee_id', 'employee_health_certificates.employee_id')
                ->where(fn ($query) => $query->whereColumn('newer.expires_on', '>', 'employee_health_certificates.expires_on')
                    ->orWhere(fn ($query) => $query->whereColumn('newer.expires_on', 'employee_health_certificates.expires_on')->whereColumn('newer.id', '>', 'employee_health_certificates.id'))))
            ->with('employee.branch.client')
            ->get();

        $trainings = EmployeeTraining::query()
            ->whereNotNull('expires_on')
            ->where('expires_on', '<=', $limit)
            ->where('result', '!=', 'failed')
            ->where(fn (Builder $query): Builder => $query->whereNull('alert_stage')->orWhere('alert_stage', '>', 0))
            ->whereHas('employee', fn (Builder $query): Builder => $this->eligible($query))
            ->whereNotExists(fn ($query) => $query->from('employee_trainings as newer')
                ->whereColumn('newer.employee_id', 'employee_trainings.employee_id')
                ->whereColumn('newer.training_course_id', 'employee_trainings.training_course_id')
                ->where('newer.result', '!=', 'failed')
                ->where(fn ($query) => $query->whereColumn('newer.trained_on', '>', 'employee_trainings.trained_on')
                    ->orWhere(fn ($query) => $query->whereColumn('newer.trained_on', 'employee_trainings.trained_on')->whereColumn('newer.id', '>', 'employee_trainings.id'))))
            ->with(['employee.branch.client', 'course'])
            ->get();

        /** @var Collection<int, list<array{employee: Employee, document: array<string, string>|string, date: string, days: int, record: Model, stage: int}>> $byBranch */
        $byBranch = collect();

        foreach ($certificates as $certificate) {
            $this->collect($byBranch, $certificate, $certificate->employee, ['ar' => __('employees.health_certificate', [], 'ar'), 'en' => __('employees.health_certificate', [], 'en')], $window);
        }

        foreach ($trainings as $training) {
            $this->collect($byBranch, $training, $training->employee, NameText::of($training->course), $window);
        }

        $sent = 0;

        foreach ($byBranch as $items) {
            $branch = $items[0]['employee']->branch;
            $this->notifier->employeeDocumentsExpiring($branch, $items);

            foreach ($items as $item) {
                $item['record']->forceFill(['alert_stage' => $item['stage']])->saveQuietly();
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Active employees of active companies whose plan has the PRP module (the module holding employees).
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    private function eligible(Builder $query): Builder
    {
        return $query->where('active', true)
            ->whereHas('client', fn (Builder $query): Builder => $query->where('status', ClientStatus::Active))
            ->whereHas('branch', fn (Builder $query): Builder => $query->where('active', true));
    }

    /**
     * @param  Collection<int, list<array<string, mixed>>>  $byBranch
     * @param  array{ar: string, en: string, ref?: string}|string  $document  stored as a bilingual name (NameText)
     */
    private function collect(Collection $byBranch, EmployeeHealthCertificate|EmployeeTraining $record, Employee $employee, array|string $document, int $window): void
    {
        $client = $employee->branch->client;

        if (! $this->hasModule($client)) {
            return;
        }

        $days = (int) today()->diffInDays($record->expires_on, absolute: false);
        $stage = $days <= 0 ? 0 : ($days <= 7 ? 7 : $window);

        if ($record->alert_stage !== null && $stage >= $record->alert_stage) {
            return;
        }

        $items = $byBranch->get($employee->branch_id, []);
        $items[] = ['employee' => $employee, 'document' => $document, 'date' => $record->expires_on->toDateString(), 'days' => $days, 'record' => $record, 'stage' => $stage];
        $byBranch->put($employee->branch_id, $items);
    }

    private function hasModule(Client $client): bool
    {
        return (bool) $client->subscription?->plan?->hasModule(PlanModule::Prp);
    }
}
