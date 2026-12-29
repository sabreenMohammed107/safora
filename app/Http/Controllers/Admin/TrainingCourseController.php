<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrainingCourseRequest;
use App\Models\EmployeeTraining;
use App\Models\Setting;
use App\Models\TrainingCourse;
use App\Services\Employees\EmployeeRegister;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * HACCP center «الدورات التدريبية»: SAFORA's training course library that every client sees under
 * «العاملون والشهادات» (TRN-01…), who each course is required for, and how many days before an expiry
 * the clients are warned. Courses are deactivated, never deleted.
 */
class TrainingCourseController extends Controller
{
    public function index(EmployeeRegister $register): View
    {
        return view('admin.haccp.trainings.index', [
            'courses' => TrainingCourse::query()->library()->orderBy('sort_order')->orderBy('code')->get(),
            'used' => EmployeeTraining::query()->selectRaw('training_course_id, count(*) as total')->groupBy('training_course_id')->pluck('total', 'training_course_id'),
            'alertDays' => $register->alertDays(),
        ]);
    }

    public function store(TrainingCourseRequest $request): RedirectResponse
    {
        $last = TrainingCourse::query()->library()->where('code', 'like', 'TRN-%')->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 4))->max() ?? 0;
        $course = TrainingCourse::create([...$request->courseData(), 'client_id' => null, 'code' => sprintf('TRN-%02d', $last + 1)]);

        return redirect()->route('admin.haccp.trainings.index')->with('status', __('employees.flash.course_saved', ['code' => $course->code]));
    }

    public function update(TrainingCourseRequest $request, TrainingCourse $course): RedirectResponse
    {
        abort_unless($course->isSafora(), 404);
        $course->update($request->courseData());

        return redirect()->route('admin.haccp.trainings.index')->with('status', __('employees.flash.course_saved', ['code' => $course->code]));
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['alert_days' => ['required', 'integer', 'between:1,180']],
            attributes: ['alert_days' => __('employees.admin.alert_days')],
        );
        Setting::write(EmployeeRegister::SETTING_KEY, ['alert_days' => (int) $data['alert_days']]);

        return redirect()->route('admin.haccp.trainings.index')->with('status', __('employees.flash.settings_saved'));
    }
}
