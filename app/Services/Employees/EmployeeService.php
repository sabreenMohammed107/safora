<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use App\Services\Translation\NameText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Writes the employees register: employees (EMP-001 per company, deactivated never deleted), health
 * certificates, training records (one, or one per attendee of a group session) and the company's own
 * courses (CT-01…). Files go to the private disk under `clients/{id}/employees/`. Every change is
 * audited by Eloquent; the main ones also go on the client timeline.
 */
class EmployeeService
{
    /**
     * @param  array<string, mixed>  $data  employee fields
     * @param  array<string, mixed>|null  $certificate  optional first health certificate
     */
    public function create(ClientBranch $branch, array $data, ClientUser $actor, ?array $certificate = null, ?UploadedFile $file = null): Employee
    {
        return $this->withFiles(function (array &$stored) use ($branch, $data, $actor, $certificate, $file): Employee {
            $client = Client::query()->lockForUpdate()->findOrFail($branch->client_id);

            $employee = Employee::create([
                ...$data,
                'client_id' => $client->id,
                'branch_id' => $branch->id,
                'code' => $this->nextEmployeeCode($client),
            ]);

            if ($certificate !== null) {
                $this->storeCertificate($employee, $certificate, $file, $stored);
            }

            $client->logActivity('employee_added', ['code' => $employee->code, 'name' => NameText::of($employee), 'branch' => NameText::of($branch)], $actor);

            return $employee;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, array $data): Employee
    {
        $employee->update($data);

        return $employee;
    }

    public function setActive(Employee $employee, bool $active, ClientUser $actor): void
    {
        $employee->update(['active' => $active, 'is_food_safety_officer' => $active && $employee->is_food_safety_officer]);
        $employee->client->logActivity($active ? 'employee_reactivated' : 'employee_deactivated', ['code' => $employee->code, 'name' => NameText::of($employee)], $actor);
    }

    public function setOfficer(Employee $employee, bool $officer): void
    {
        $employee->update(['is_food_safety_officer' => $officer && $employee->active]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addCertificate(Employee $employee, array $data, ClientUser $actor, ?UploadedFile $file = null): EmployeeHealthCertificate
    {
        return $this->withFiles(function (array &$stored) use ($employee, $data, $actor, $file): EmployeeHealthCertificate {
            $certificate = $this->storeCertificate($employee, $data, $file, $stored);
            $employee->client->logActivity('health_certificate_added', ['code' => $employee->code, 'name' => NameText::of($employee), 'date' => $certificate->expires_on->toDateString()], $actor);

            return $certificate;
        });
    }

    /**
     * @param  array<string, mixed>  $data  course, date, provider… (`expires_on` null = from the course validity)
     */
    public function addTraining(Employee $employee, TrainingCourse $course, array $data, ClientUser $actor, ?UploadedFile $file = null): EmployeeTraining
    {
        return $this->withFiles(function (array &$stored) use ($employee, $course, $data, $actor, $file): EmployeeTraining {
            $attachment = $file !== null ? $this->storeFile($file, "clients/{$employee->client_id}/employees/{$employee->id}", $stored) : [];
            $training = $this->storeTraining($employee, $course, $data, $attachment);
            $employee->client->logActivity('training_recorded', ['code' => $employee->code, 'name' => NameText::of($employee), 'course' => NameText::of($course)], $actor);

            return $training;
        });
    }

    /**
     * One group session: a training record per attendee, sharing the session code and the attendance file.
     *
     * @param  array<int, string>  $attendees  employee id => result
     * @param  array<string, mixed>  $data
     * @return int records created
     */
    public function recordSession(ClientBranch $branch, TrainingCourse $course, array $data, array $attendees, ClientUser $actor, ?UploadedFile $file = null): int
    {
        return $this->withFiles(function (array &$stored) use ($branch, $course, $data, $attendees, $actor, $file): int {
            $employees = Employee::query()->where('branch_id', $branch->id)->where('active', true)->whereKey(array_keys($attendees))->get();
            $session = 'SES-'.now()->format('ymd-His');
            $attachment = $file !== null ? $this->storeFile($file, "clients/{$branch->client_id}/employees/sessions", $stored) : [];

            foreach ($employees as $employee) {
                $this->storeTraining($employee, $course, [...$data, 'result' => $attendees[$employee->id], 'session_code' => $session], $attachment);
            }

            $branch->client->logActivity('training_session_recorded', ['course' => NameText::of($course), 'count' => $employees->count(), 'branch' => NameText::of($branch)], $actor);

            return $employees->count();
        });
    }

    public function deleteCertificate(EmployeeHealthCertificate $certificate): void
    {
        $path = $certificate->file_path;
        $certificate->delete();
        $this->deleteFileIfUnused($path);
    }

    public function deleteTraining(EmployeeTraining $training): void
    {
        $path = $training->file_path;
        $training->delete();
        $this->deleteFileIfUnused($path);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCourse(Client $client, array $data): TrainingCourse
    {
        return DB::transaction(function () use ($client, $data): TrainingCourse {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);
            $last = TrainingCourse::query()->where('client_id', $locked->id)->where('code', 'like', 'CT-%')->pluck('code')
                ->map(fn (string $code): int => (int) substr($code, 3))->max() ?? 0;

            return TrainingCourse::create([...$data, 'client_id' => $locked->id, 'code' => sprintf('CT-%02d', $last + 1)]);
        });
    }

    public function expiryFor(TrainingCourse $course, string $trainedOn): ?string
    {
        return $course->expires() ? Carbon::parse($trainedOn)->addMonths((int) $course->validity_months)->toDateString() : null;
    }

    private function nextEmployeeCode(Client $client): string
    {
        $last = Employee::query()->where('client_id', $client->id)->pluck('code')
            ->map(fn (string $code): int => (int) preg_replace('/\D/', '', $code))->max() ?? 0;

        return sprintf('EMP-%03d', $last + 1);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $stored
     */
    private function storeCertificate(Employee $employee, array $data, ?UploadedFile $file, array &$stored): EmployeeHealthCertificate
    {
        $attachment = $file !== null ? $this->storeFile($file, "clients/{$employee->client_id}/employees/{$employee->id}", $stored) : [];

        return EmployeeHealthCertificate::create([...$data, ...$attachment, 'client_id' => $employee->client_id, 'employee_id' => $employee->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $attachment
     */
    private function storeTraining(Employee $employee, TrainingCourse $course, array $data, array $attachment): EmployeeTraining
    {
        $data['expires_on'] = ($data['expires_on'] ?? null) ?: $this->expiryFor($course, (string) $data['trained_on']);

        return EmployeeTraining::create([
            ...$data,
            ...$attachment,
            'client_id' => $employee->client_id,
            'employee_id' => $employee->id,
            'training_course_id' => $course->id,
        ]);
    }

    /**
     * @param  list<string>  $stored
     * @return array{file_path: string, file_name: string, file_mime: string}
     */
    private function storeFile(UploadedFile $file, string $folder, array &$stored): array
    {
        $path = $file->store($folder, EmployeeTraining::DISK);
        $stored[] = $path;

        return [
            'file_path' => $path,
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 150),
            'file_mime' => (string) $file->getMimeType(),
        ];
    }

    private function deleteFileIfUnused(?string $path): void
    {
        if ($path === null) {
            return;
        }

        $used = EmployeeTraining::query()->where('file_path', $path)->exists()
            || EmployeeHealthCertificate::query()->where('file_path', $path)->exists();

        if (! $used) {
            Storage::disk(EmployeeTraining::DISK)->delete($path);
        }
    }

    /**
     * Runs the work in a transaction and removes the files it stored if anything fails.
     *
     * @template T
     *
     * @param  callable(list<string>&): T  $work
     * @return T
     */
    private function withFiles(callable $work): mixed
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($work, &$stored): mixed {
                return $work($stored);
            });
        } catch (Throwable $exception) {
            Storage::disk(EmployeeTraining::DISK)->delete($stored);

            throw $exception;
        }
    }
}
