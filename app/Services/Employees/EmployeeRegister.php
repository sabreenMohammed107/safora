<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Enums\ClientPermission;
use App\Enums\EmployeeStanding;
use App\Enums\TrainingAudience;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Models\Setting;
use App\Models\TrainingCourse;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reads the employees register: who may see which employees, where each one stands (valid / expiring /
 * expired / missing against today and the alert window), and the per-branch overview shown to SAFORA
 * staff and agents. Writes live in EmployeeService.
 */
class EmployeeRegister
{
    public const string SETTING_KEY = 'employees';

    public const int DEFAULT_ALERT_DAYS = 30;

    /** @var array<int, Collection<int, TrainingCourse>> */
    private array $courses = [];

    /**
     * Days before an expiry that a certificate or training counts as «expiring» (admin setting).
     */
    public function alertDays(): int
    {
        $days = (int) (Setting::read(self::SETTING_KEY)['alert_days'] ?? self::DEFAULT_ALERT_DAYS);

        return max(1, min(180, $days));
    }

    /**
     * SAFORA's active courses plus the company's own.
     *
     * @return Collection<int, TrainingCourse>
     */
    public function courses(Client $client): Collection
    {
        return $this->courses[$client->id] ??= TrainingCourse::query()->availableTo($client->id)->get();
    }

    public function standing(?CarbonInterface $expiresOn): EmployeeStanding
    {
        if ($expiresOn === null) {
            return EmployeeStanding::Valid;
        }

        if ($expiresOn->lt(today())) {
            return EmployeeStanding::Expired;
        }

        return $expiresOn->lte(today()->addDays($this->alertDays())) ? EmployeeStanding::Expiring : EmployeeStanding::Valid;
    }

    /**
     * Employees the user may see: owners every active branch, others their own branch; narrowed to the
     * open branch unless the owner is in all-branches mode.
     *
     * @return Builder<Employee>
     */
    public function visibleTo(ClientUser $user, ?ClientBranch $branch): Builder
    {
        $branchIds = $branch !== null ? [$branch->id] : $user->accessibleBranches()->pluck('id')->all();

        return Employee::query()->where('client_id', $user->client_id)->whereIn('branch_id', $branchIds);
    }

    public function canView(ClientUser $user, Employee $employee): bool
    {
        return $employee->client_id === $user->client_id
            && $user->hasPermission(ClientPermission::EmployeesView)
            && ($user->isOwner() || $employee->branch_id === $user->branch_id);
    }

    /**
     * Changes are made in the open branch only (all-branches mode is read-only).
     */
    public function canManage(ClientUser $user, Employee $employee, ?ClientBranch $openBranch): bool
    {
        return $this->canView($user, $employee)
            && $user->hasPermission(ClientPermission::EmployeesManage)
            && $openBranch !== null
            && $openBranch->id === $employee->branch_id;
    }

    /**
     * @param  Collection<int, Employee>  $employees  with `certificates` and `trainings` loaded
     * @return Collection<int, EmployeeSummary>
     */
    public function summaries(Collection $employees, Client $client): Collection
    {
        $courses = $this->courses($client);

        return $employees->map(fn (Employee $employee): EmployeeSummary => $this->summarize($employee, $courses))->values();
    }

    /**
     * @param  Collection<int, TrainingCourse>|null  $courses
     */
    public function summarize(Employee $employee, ?Collection $courses = null): EmployeeSummary
    {
        $courses ??= $this->courses($employee->client);
        $employee->loadMissing(['certificates', 'trainings']);

        $certificate = $employee->certificates->sortByDesc(fn (EmployeeHealthCertificate $item): string => $item->expires_on->format('Ymd').sprintf('%010d', $item->id))->first();
        $certificateStanding = $certificate === null ? EmployeeStanding::Missing : $this->standing($certificate->expires_on);

        $latest = $employee->trainings
            ->filter(fn (EmployeeTraining $training): bool => $training->counts())
            ->sortByDesc(fn (EmployeeTraining $training): string => $training->trained_on->format('Ymd').sprintf('%010d', $training->id))
            ->unique('training_course_id')
            ->keyBy('training_course_id');

        $rows = [];

        foreach ($courses as $course) {
            $required = $course->audience->requires($employee);
            $training = $latest->get($course->id);

            if (! $required && $training === null) {
                continue;
            }

            $rows[$course->id] = [
                'course' => $course,
                'required' => $required,
                'training' => $training,
                'standing' => $training === null ? EmployeeStanding::Missing : $this->standing($training->expires_on),
            ];
        }

        $required = array_map(fn (array $row): EmployeeStanding => $row['standing'], array_filter($rows, fn (array $row): bool => $row['required']));

        return new EmployeeSummary(
            $employee,
            $certificate,
            $certificateStanding,
            $rows,
            EmployeeStanding::worst([$certificateStanding, ...$required]),
        );
    }

    /**
     * Active employees of the branches, with what the summaries need.
     *
     * @param  list<int>  $branchIds
     * @return Collection<int, Employee>
     */
    public function activeEmployees(int $clientId, array $branchIds): Collection
    {
        return Employee::query()
            ->where('client_id', $clientId)
            ->whereIn('branch_id', $branchIds)
            ->where('active', true)
            ->with(['certificates', 'trainings', 'branch'])
            ->orderBy('code')
            ->get();
    }

    /**
     * Whether the branch has a food safety officer holding a valid officer course (the banner on the list).
     *
     * @param  Collection<int, EmployeeSummary>  $summaries  of the branch's active employees
     */
    public function hasQualifiedOfficer(Collection $summaries, Client $client): bool
    {
        $officerCourses = $this->courses($client)->filter(fn (TrainingCourse $course): bool => $course->audience === TrainingAudience::FoodSafetyOfficers);

        return $summaries->contains(fn (EmployeeSummary $summary): bool => $summary->employee->is_food_safety_officer
            && ($officerCourses->isEmpty() || $officerCourses->contains(fn (TrainingCourse $course): bool => $summary->holdsValid($course))));
    }

    /**
     * Per active branch: employees, valid / expiring / expired-or-missing health certificates, employees
     * missing a required course, and the food safety officer (admin client page, agent client page).
     *
     * @return list<array{branch: ClientBranch, employees: int, valid: int, expiring: int, expired: int, missing_training: int, officer: string|null}>
     */
    public function branchOverview(Client $client): array
    {
        $branches = $client->branches()->active()->orderBy('code')->get();
        $summaries = $this->summaries($this->activeEmployees($client->id, $branches->pluck('id')->all()), $client)
            ->groupBy(fn (EmployeeSummary $summary): int => $summary->employee->branch_id);

        return $branches->map(function (ClientBranch $branch) use ($summaries): array {
            /** @var Collection<int, EmployeeSummary> $rows */
            $rows = $summaries->get($branch->id, collect());

            return [
                'branch' => $branch,
                'employees' => $rows->count(),
                'valid' => $rows->filter(fn (EmployeeSummary $row): bool => $row->certificateStanding === EmployeeStanding::Valid)->count(),
                'expiring' => $rows->filter(fn (EmployeeSummary $row): bool => $row->certificateStanding === EmployeeStanding::Expiring)->count(),
                'expired' => $rows->filter(fn (EmployeeSummary $row): bool => $row->certificateStanding->isProblem())->count(),
                'missing_training' => $rows->filter(fn (EmployeeSummary $row): bool => $row->missesTraining())->count(),
                'officer' => $rows->first(fn (EmployeeSummary $row): bool => $row->employee->is_food_safety_officer)?->employee->name,
            ];
        })->all();
    }

    /**
     * Health certificates and required trainings that are expiring or expired, soonest first (home card).
     *
     * @param  Collection<int, EmployeeSummary>  $summaries
     * @return Collection<int, array{employee: Employee, document: string, date: CarbonInterface, standing: EmployeeStanding}>
     */
    public function upcoming(Collection $summaries): Collection
    {
        $items = collect();

        foreach ($summaries as $summary) {
            if ($summary->certificate !== null && $summary->certificateStanding !== EmployeeStanding::Valid) {
                $items->push(['employee' => $summary->employee, 'document' => __('employees.health_certificate'), 'date' => $summary->certificate->expires_on, 'standing' => $summary->certificateStanding]);
            }

            foreach ($summary->courses as $row) {
                if ($row['training']?->expires_on !== null && in_array($row['standing'], [EmployeeStanding::Expiring, EmployeeStanding::Expired], true)) {
                    $items->push(['employee' => $summary->employee, 'document' => (string) $row['course']->name, 'date' => $row['training']->expires_on, 'standing' => $row['standing']]);
                }
            }
        }

        return $items->sortBy(fn (array $item): string => $item['date']->format('Ymd'))->values();
    }

    /**
     * Per course, among the given employees: who holds it (valid or expiring), who must hold it, how many
     * of those are covered, and how many hold it but are expiring (course cards and course page).
     *
     * @param  Collection<int, EmployeeSummary>  $summaries
     * @param  Collection<int, TrainingCourse>  $courses
     * @return array<int, array{holders: int, required: int, covered: int, expiring: int}> keyed by course id
     */
    public function courseStats(Collection $summaries, Collection $courses): array
    {
        $stats = [];

        foreach ($courses as $course) {
            $row = ['holders' => 0, 'required' => 0, 'covered' => 0, 'expiring' => 0];

            foreach ($summaries as $summary) {
                $item = $summary->course($course->id);

                if ($item === null) {
                    continue;
                }

                $holds = $item['training'] !== null && ! $item['standing']->isProblem();
                $row['holders'] += $holds ? 1 : 0;
                $row['expiring'] += $holds && $item['standing'] === EmployeeStanding::Expiring ? 1 : 0;
                $row['required'] += $item['required'] ? 1 : 0;
                $row['covered'] += $item['required'] && $holds ? 1 : 0;
            }

            $stats[$course->id] = $row;
        }

        return $stats;
    }

    /**
     * Active employees whose health certificate is expired or missing (sidebar badge, agent list marker).
     *
     * @param  list<int>|null  $branchIds  null = every branch of the companies
     * @param  list<int>  $clientIds
     * @return array<int, int> client id => count
     */
    public function expiredCertificateCounts(array $clientIds, ?array $branchIds = null): array
    {
        if ($clientIds === []) {
            return [];
        }

        return Employee::query()
            ->whereIn('client_id', $clientIds)
            ->when($branchIds !== null, fn (Builder $query): Builder => $query->whereIn('branch_id', $branchIds))
            ->where('active', true)
            ->whereDoesntHave('certificates', fn (Builder $query): Builder => $query->where('expires_on', '>=', today()->toDateString()))
            ->selectRaw('client_id, count(*) as total')
            ->groupBy('client_id')
            ->pluck('total', 'client_id')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }
}
