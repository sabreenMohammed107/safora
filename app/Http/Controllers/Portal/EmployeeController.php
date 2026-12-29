<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ClientPermission;
use App\Enums\EmployeeCategory;
use App\Enums\EmployeeStanding;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\EmployeeRequest;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Services\Employees\EmployeeRegister;
use App\Services\Employees\EmployeeService;
use App\Services\Employees\EmployeeSummary;
use App\Services\PortalSession;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal «العاملون والشهادات»: the employees of the open branch (owners: all their branches in
 * all-branches mode, read-only), with their health certificate and training standing, the training
 * matrix, the printable register and a CSV export. Changes need employees.manage and an open branch.
 */
class EmployeeController extends Controller
{
    /** @var list<string> */
    public const array TABS = ['all', 'expiring', 'expired', 'missing_training', 'inactive'];

    public function index(Request $request, PortalSession $portal, EmployeeRegister $register): View
    {
        $user = $portal->user();
        $branch = $portal->currentBranch();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'all';

        $summaries = $this->summaries($user, $branch, $register, withInactive: true);
        [$active, $inactive] = $summaries->partition(fn (EmployeeSummary $row): bool => $row->employee->active);

        $counts = [
            'all' => $active->count(),
            'valid' => $active->filter(fn (EmployeeSummary $row): bool => $row->standing === EmployeeStanding::Valid)->count(),
            'expiring' => $active->filter(fn (EmployeeSummary $row): bool => $row->hasExpiring())->count(),
            'expired' => $active->filter(fn (EmployeeSummary $row): bool => $row->certificateStanding->isProblem())->count(),
            'missing_training' => $active->filter(fn (EmployeeSummary $row): bool => $row->missesTraining())->count(),
            'inactive' => $inactive->count(),
        ];

        $rows = match ($tab) {
            'expiring' => $active->filter(fn (EmployeeSummary $row): bool => $row->hasExpiring()),
            'expired' => $active->filter(fn (EmployeeSummary $row): bool => $row->certificateStanding->isProblem()),
            'missing_training' => $active->filter(fn (EmployeeSummary $row): bool => $row->missesTraining()),
            'inactive' => $inactive,
            default => $active,
        };

        return view('portal.employees.index', [
            'branch' => $branch,
            'tab' => $tab,
            'counts' => $counts,
            'rows' => $rows->values(),
            'withoutOfficer' => $this->branchesWithoutOfficer($user, $branch, $active, $register),
            'canManage' => $branch !== null && $user->hasPermission(ClientPermission::EmployeesManage),
        ]);
    }

    /**
     * «الشهادات الصحية»: one card per active employee in view with the health certificate that counts
     * (or none), soonest expiry first; filtered in the browser by standing.
     */
    public function certificates(PortalSession $portal, EmployeeRegister $register): View
    {
        $user = $portal->user();
        $branch = $portal->currentBranch();
        $rank = array_flip(array_map(fn (EmployeeStanding $case): string => $case->value, EmployeeStanding::cases()));

        $rows = $this->summaries($user, $branch, $register)
            ->sortBy(fn (EmployeeSummary $row): string => $rank[$row->certificateStanding->value].($row->certificate?->expires_on->format('Ymd') ?? '00000000'))
            ->values();

        return view('portal.employees.certificates', [
            'branch' => $branch,
            'rows' => $rows,
            'counts' => collect(EmployeeStanding::cases())->mapWithKeys(fn (EmployeeStanding $standing): array => [
                $standing->value => $rows->filter(fn (EmployeeSummary $row): bool => $row->certificateStanding === $standing)->count(),
            ])->all(),
            'alertDays' => $register->alertDays(),
            'canManage' => $branch !== null && $user->hasPermission(ClientPermission::EmployeesManage),
        ]);
    }

    public function export(PortalSession $portal, EmployeeRegister $register): StreamedResponse
    {
        $rows = $this->summaries($portal->user(), $portal->currentBranch(), $register);
        $yes = __('employees.yes');
        $no = __('employees.no');

        return response()->streamDownload(function () use ($rows, $yes, $no): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                __('employees.fields.code'), __('employees.fields.name'), __('employees.fields.branch'), __('employees.fields.job_title'),
                __('employees.fields.category'), __('employees.fields.handles_food'), __('employees.fields.certificate_number'),
                __('employees.fields.expires_on'), __('employees.columns.certificate'), __('employees.columns.training'),
                __('employees.fields.officer'),
            ]);

            foreach ($rows as $row) {
                $employee = $row->employee;
                fputcsv($out, [
                    $employee->code, $employee->name, $employee->branch->name, $employee->job_title, $employee->category->label(),
                    $employee->handles_food ? $yes : $no, $row->certificate?->number, $row->certificate?->expires_on->toDateString(),
                    $row->certificateStanding->label(), $row->heldCount().' / '.$row->requiredCount(), $employee->is_food_safety_officer ? $yes : $no,
                ]);
            }

            fclose($out);
        }, 'employees-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The register on A4 (company logo, table, food safety officer and signature).
     */
    public function print(PortalSession $portal, EmployeeRegister $register): View
    {
        $user = $portal->user();
        $branch = $portal->currentBranch();
        $rows = $this->summaries($user, $branch, $register);

        return view('portal.employees.print', [
            'client' => $user->client,
            'branch' => $branch,
            'rows' => $rows,
            'officers' => $rows->filter(fn (EmployeeSummary $row): bool => $row->employee->is_food_safety_officer)->map(fn (EmployeeSummary $row): string => $row->employee->name)->values(),
        ]);
    }

    /**
     * Employees × courses: ✓ valid, ⚠ expiring, ✗ expired or missing, — not required.
     */
    public function matrix(PortalSession $portal, EmployeeRegister $register): View
    {
        $user = $portal->user();
        $branch = $portal->currentBranch();

        return view('portal.employees.matrix', [
            'branch' => $branch,
            'rows' => $this->summaries($user, $branch, $register),
            'courses' => $register->courses($user->client),
            'canManage' => $branch !== null && $user->hasPermission(ClientPermission::EmployeesManage),
        ]);
    }

    public function create(PortalSession $portal): View
    {
        $branch = $this->openBranch($portal);

        return view('portal.employees.form', [
            'employee' => new Employee(['category' => EmployeeCategory::FoodHandler, 'handles_food' => true]),
            'branch' => $branch,
            'users' => $this->linkableUsers($portal->user()),
        ]);
    }

    public function store(EmployeeRequest $request, PortalSession $portal, EmployeeService $employees): RedirectResponse
    {
        $branch = $this->openBranch($portal);
        $employee = $employees->create($branch, $request->employeeData(), $portal->user(), $request->certificateData(), $request->file('certificate_file'));

        return redirect()->route('portal.employees.show', $employee)->with('status', __('employees.flash.created', ['code' => $employee->code]));
    }

    public function show(Request $request, Employee $employee, PortalSession $portal, EmployeeRegister $register): View
    {
        $user = $portal->user();
        abort_unless($register->canView($user, $employee), 404);
        $employee->load(['branch', 'user', 'certificates', 'trainings.course']);

        return view('portal.employees.show', [
            'employee' => $employee,
            'summary' => $register->summarize($employee),
            'certificates' => $employee->certificates->sortByDesc(fn (EmployeeHealthCertificate $item): string => $item->expires_on->format('Ymd').sprintf('%010d', $item->id))->values(),
            'trainings' => $employee->trainings->sortByDesc(fn (EmployeeTraining $item): string => $item->trained_on->format('Ymd').sprintf('%010d', $item->id))->values(),
            'courses' => $register->courses($user->client),
            'canManage' => $register->canManage($user, $employee, $portal->currentBranch()),
            'openCourse' => $request->integer('course') ?: null,
        ]);
    }

    public function edit(Employee $employee, PortalSession $portal, EmployeeRegister $register): View
    {
        $this->authorizeManage($employee, $portal, $register);

        return view('portal.employees.form', [
            'employee' => $employee,
            'branch' => $employee->branch,
            'users' => $this->linkableUsers($portal->user()),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee, PortalSession $portal, EmployeeRegister $register, EmployeeService $employees): RedirectResponse
    {
        $this->authorizeManage($employee, $portal, $register);
        $employees->update($employee, $request->employeeData());

        return redirect()->route('portal.employees.show', $employee)->with('status', __('employees.flash.saved'));
    }

    public function status(Employee $employee, PortalSession $portal, EmployeeRegister $register, EmployeeService $employees): RedirectResponse
    {
        $this->authorizeManage($employee, $portal, $register, allowInactive: true);
        $employees->setActive($employee, ! $employee->active, $portal->user());

        return back()->with('status', __($employee->active ? 'employees.flash.reactivated' : 'employees.flash.deactivated', ['name' => $employee->name]));
    }

    public function officer(Employee $employee, PortalSession $portal, EmployeeRegister $register, EmployeeService $employees): RedirectResponse
    {
        $this->authorizeManage($employee, $portal, $register);
        $employees->setOfficer($employee, ! $employee->is_food_safety_officer);

        return back()->with('status', __($employee->is_food_safety_officer ? 'employees.flash.officer_set' : 'employees.flash.officer_unset', ['name' => $employee->name]));
    }

    /**
     * @return Collection<int, EmployeeSummary>
     */
    private function summaries(ClientUser $user, ?ClientBranch $branch, EmployeeRegister $register, bool $withInactive = false): Collection
    {
        $employees = $register->visibleTo($user, $branch)
            ->when(! $withInactive, fn ($query) => $query->where('active', true))
            ->with(['certificates', 'trainings', 'branch'])
            ->orderBy('code')
            ->get();

        return $register->summaries($employees, $user->client);
    }

    /**
     * Branches in view whose active employees include no food safety officer with a valid officer course.
     *
     * @param  Collection<int, EmployeeSummary>  $active
     * @return Collection<int, ClientBranch>
     */
    private function branchesWithoutOfficer(ClientUser $user, ?ClientBranch $branch, Collection $active, EmployeeRegister $register): Collection
    {
        $branches = $branch !== null ? collect([$branch]) : $user->accessibleBranches()->get();
        $byBranch = $active->groupBy(fn (EmployeeSummary $row): int => $row->employee->branch_id);

        return $branches->reject(fn (ClientBranch $item): bool => $register->hasQualifiedOfficer($byBranch->get($item->id, collect()), $user->client))->values();
    }

    private function openBranch(PortalSession $portal): ClientBranch
    {
        return $portal->currentBranch() ?? throw new HttpResponseException(
            redirect()->route('portal.employees.index')->with('error', __('employees.choose_branch')),
        );
    }

    private function authorizeManage(Employee $employee, PortalSession $portal, EmployeeRegister $register, bool $allowInactive = false): void
    {
        abort_unless($register->canView($portal->user(), $employee), 404);
        abort_unless($register->canManage($portal->user(), $employee, $portal->currentBranch()), 403);
        abort_unless($allowInactive || $employee->active, 403);
    }

    /**
     * Portal accounts of the company that can be linked to an employee (never the support accounts).
     *
     * @return Collection<int, ClientUser>
     */
    private function linkableUsers(ClientUser $user): Collection
    {
        return $user->client->users()->where('active', true)->orderBy('name')->get(['id', 'name', 'email']);
    }
}
