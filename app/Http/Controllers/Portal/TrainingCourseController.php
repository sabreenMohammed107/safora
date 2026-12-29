<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ClientPermission;
use App\Enums\EmployeeStanding;
use App\Http\Controllers\Controller;
use App\Http\Requests\TrainingCourseRequest;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use App\Services\Employees\EmployeeRegister;
use App\Services\Employees\EmployeeService;
use App\Services\Employees\EmployeeSummary;
use App\Services\PortalSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The courses a company works with, as a course catalogue: SAFORA's library (read-only here) and the
 * company's own (CT-01…), which owners add and edit. Each card and course page shows who in view holds
 * the course and how many of those who must hold it are covered. Courses are deactivated, never deleted.
 */
class TrainingCourseController extends Controller
{
    public function index(PortalSession $portal, EmployeeRegister $register): View
    {
        $user = $portal->user();
        $branch = $portal->currentBranch();
        $library = TrainingCourse::query()->library()->where('active', true)->orderBy('sort_order')->orderBy('code')->get();
        $own = TrainingCourse::query()->where('client_id', $user->client_id)->orderBy('code')->get();
        $summaries = $this->summaries($user, $branch, $register);
        $stats = $register->courseStats($summaries, $library->concat($own));

        $hoursDone = EmployeeTraining::query()
            ->where('employee_trainings.client_id', $user->client_id)
            ->whereIn('employee_trainings.employee_id', $summaries->map(fn (EmployeeSummary $row): int => $row->employee->id)->all())
            ->where('employee_trainings.result', '!=', 'failed')
            ->join('training_courses', 'training_courses.id', '=', 'employee_trainings.training_course_id')
            ->sum('training_courses.hours');

        return view('portal.employees.courses', [
            'branch' => $branch,
            'library' => $library,
            'own' => $own,
            'stats' => $stats,
            'popular' => collect($stats)->filter(fn (array $row): bool => $row['holders'] > 0)->sortByDesc('holders')->keys()->first(),
            'employeeCount' => $summaries->count(),
            'hoursDone' => (int) $hoursDone,
            'canEdit' => $user->isOwner(),
            'canManage' => $branch !== null && $user->hasPermission(ClientPermission::EmployeesManage),
        ]);
    }

    /**
     * The course page: cover, description, topics, and the employees in view who hold it, whose
     * training expired, and who must hold it but have none.
     */
    public function show(string $courseCode, PortalSession $portal, EmployeeRegister $register): View
    {
        $user = $portal->user();
        $branch = $portal->currentBranch();
        $course = TrainingCourse::query()
            ->where('code', $courseCode)
            ->where(fn (Builder $query): Builder => $query
                ->where(fn (Builder $query): Builder => $query->whereNull('client_id')->where('active', true))
                ->orWhere('client_id', $user->client_id))
            ->firstOrFail();

        $summaries = $this->summaries($user, $branch, $register);
        $rows = $summaries
            ->map(function (EmployeeSummary $summary) use ($course): ?array {
                $item = $summary->course($course->id);

                return $item === null ? null : ['summary' => $summary, ...$item];
            })
            ->filter()
            ->values();

        return view('portal.employees.course', [
            'branch' => $branch,
            'course' => $course,
            'stats' => $register->courseStats($summaries, collect([$course]))[$course->id],
            'holders' => $rows->filter(fn (array $row): bool => $row['training'] !== null && ! $row['standing']->isProblem())
                ->sortBy(fn (array $row): string => $row['training']->expires_on?->format('Ymd') ?? '99999999')->values(),
            'expired' => $rows->filter(fn (array $row): bool => $row['standing'] === EmployeeStanding::Expired)->values(),
            'missing' => $rows->filter(fn (array $row): bool => $row['required'] && $row['training'] === null)->values(),
            'canManage' => $branch !== null && $user->hasPermission(ClientPermission::EmployeesManage),
        ]);
    }

    public function store(TrainingCourseRequest $request, PortalSession $portal, EmployeeService $employees): RedirectResponse
    {
        abort_unless($portal->user()->isOwner(), 403);
        $course = $employees->createCourse($portal->user()->client, $request->courseData());

        return redirect()->route('portal.employees.courses.index')->with('status', __('employees.flash.course_saved', ['code' => $course->code]));
    }

    public function update(TrainingCourseRequest $request, TrainingCourse $trainingCourse, PortalSession $portal): RedirectResponse
    {
        abort_unless($portal->user()->isOwner(), 403);
        $trainingCourse->update($request->courseData());

        return redirect()->route('portal.employees.courses.index')->with('status', __('employees.flash.course_saved', ['code' => $trainingCourse->code]));
    }

    /**
     * Active employees in view (open branch, or every accessible branch in all-branches mode).
     *
     * @return Collection<int, EmployeeSummary>
     */
    private function summaries(ClientUser $user, ?ClientBranch $branch, EmployeeRegister $register): Collection
    {
        $employees = $register->visibleTo($user, $branch)->where('active', true)
            ->with(['certificates', 'trainings', 'branch'])->orderBy('code')->get();

        return $register->summaries($employees, $user->client);
    }
}
