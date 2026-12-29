<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrainingCourseRequest;
use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use App\Services\Employees\EmployeeService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The courses a company works with: SAFORA's library (read-only here) and the company's own (CT-01…),
 * which owners add and edit. Courses are deactivated, never deleted.
 */
class TrainingCourseController extends Controller
{
    public function index(PortalSession $portal): View
    {
        $user = $portal->user();
        $used = EmployeeTraining::query()->where('client_id', $user->client_id)
            ->selectRaw('training_course_id, count(*) as total')->groupBy('training_course_id')->pluck('total', 'training_course_id');

        return view('portal.employees.courses', [
            'library' => TrainingCourse::query()->library()->where('active', true)->orderBy('sort_order')->orderBy('code')->get(),
            'own' => TrainingCourse::query()->where('client_id', $user->client_id)->orderBy('code')->get(),
            'used' => $used,
            'canEdit' => $user->isOwner(),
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
}
