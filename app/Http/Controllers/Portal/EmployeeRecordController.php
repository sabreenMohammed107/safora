<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\EmployeeTrainingRequest;
use App\Http\Requests\Portal\HealthCertificateRequest;
use App\Http\Requests\Portal\TrainingSessionRequest;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Services\Employees\EmployeeRegister;
use App\Services\Employees\EmployeeService;
use App\Services\PortalSession;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * An employee's health certificates and training records (add, remove a mistake, open the file), and
 * the group training session that records one course for many employees of the open branch at once.
 */
class EmployeeRecordController extends Controller
{
    public function storeCertificate(HealthCertificateRequest $request, Employee $employee, PortalSession $portal, EmployeeRegister $register, EmployeeService $employees): RedirectResponse
    {
        $this->authorizeManage($employee, $portal, $register);
        $employees->addCertificate($employee, $request->certificateData(), $portal->user(), $request->file('file'));

        return redirect()->route('portal.employees.show', $employee)->with('status', __('employees.flash.certificate_added'));
    }

    public function destroyCertificate(Employee $employee, EmployeeHealthCertificate $certificate, PortalSession $portal, EmployeeRegister $register, EmployeeService $employees): RedirectResponse
    {
        abort_unless($certificate->employee_id === $employee->id, 404);
        $this->authorizeManage($employee, $portal, $register);
        $employees->deleteCertificate($certificate);

        return redirect()->route('portal.employees.show', $employee)->with('status', __('employees.flash.record_deleted'));
    }

    public function certificateFile(Employee $employee, EmployeeHealthCertificate $certificate, PortalSession $portal, EmployeeRegister $register): BinaryFileResponse
    {
        abort_unless($certificate->employee_id === $employee->id && $register->canView($portal->user(), $employee), 404);

        return $this->file($certificate->file_path, $certificate->file_name, $certificate->file_mime);
    }

    public function storeTraining(EmployeeTrainingRequest $request, Employee $employee, PortalSession $portal, EmployeeRegister $register, EmployeeService $employees): RedirectResponse
    {
        $this->authorizeManage($employee, $portal, $register);
        $employees->addTraining($employee, $request->course(), $request->trainingData(), $portal->user(), $request->file('file'));

        return redirect()->route('portal.employees.show', $employee)->with('status', __('employees.flash.training_added'));
    }

    public function destroyTraining(Employee $employee, EmployeeTraining $training, PortalSession $portal, EmployeeRegister $register, EmployeeService $employees): RedirectResponse
    {
        abort_unless($training->employee_id === $employee->id, 404);
        $this->authorizeManage($employee, $portal, $register);
        $employees->deleteTraining($training);

        return redirect()->route('portal.employees.show', $employee)->with('status', __('employees.flash.record_deleted'));
    }

    public function trainingFile(Employee $employee, EmployeeTraining $training, PortalSession $portal, EmployeeRegister $register): BinaryFileResponse
    {
        abort_unless($training->employee_id === $employee->id && $register->canView($portal->user(), $employee), 404);

        return $this->file($training->file_path, $training->file_name, $training->file_mime);
    }

    /**
     * Group session form: course, date, provider, attendance file, and the branch's active employees
     * with a tick and a result each (the course may come preselected from the matrix).
     */
    public function session(Request $request, PortalSession $portal, EmployeeRegister $register): View
    {
        $branch = $portal->currentBranch() ?? throw new HttpResponseException(
            redirect()->route('portal.employees.index')->with('error', __('employees.choose_branch')),
        );
        $user = $portal->user();

        return view('portal.employees.session', [
            'branch' => $branch,
            'courses' => $register->courses($user->client),
            'summaries' => $register->summaries($register->activeEmployees($user->client_id, [$branch->id]), $user->client),
            'selectedCourse' => $request->integer('course') ?: null,
        ]);
    }

    public function storeSession(TrainingSessionRequest $request, PortalSession $portal, EmployeeService $employees): RedirectResponse
    {
        $branch = $portal->currentBranch() ?? throw new HttpResponseException(
            redirect()->route('portal.employees.index')->with('error', __('employees.choose_branch')),
        );
        $count = $employees->recordSession($branch, $request->course(), $request->sessionData(), $request->attendees(), $portal->user(), $request->file('file'));

        return redirect()->route('portal.employees.matrix')->with('status', __('employees.flash.session_recorded', ['count' => $count]));
    }

    private function authorizeManage(Employee $employee, PortalSession $portal, EmployeeRegister $register): void
    {
        abort_unless($register->canView($portal->user(), $employee), 404);
        abort_unless($employee->active && $register->canManage($portal->user(), $employee, $portal->currentBranch()), 403);
    }

    private function file(?string $path, ?string $name, ?string $mime): BinaryFileResponse
    {
        $disk = Storage::disk(EmployeeTraining::DISK);
        abort_unless($path !== null && $disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addcslashes((string) $name, '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
