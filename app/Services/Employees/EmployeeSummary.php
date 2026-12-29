<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Enums\EmployeeStanding;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use Illuminate\Support\Collection;

/**
 * Where one employee stands today: the health certificate that counts, every course (required or held)
 * with its latest training, and the overall standing (the worst of the certificate and the required courses).
 */
final readonly class EmployeeSummary
{
    /**
     * @param  array<int, array{course: TrainingCourse, required: bool, training: EmployeeTraining|null, standing: EmployeeStanding}>  $courses  keyed by course id
     */
    public function __construct(
        public Employee $employee,
        public ?EmployeeHealthCertificate $certificate,
        public EmployeeStanding $certificateStanding,
        public array $courses,
        public EmployeeStanding $standing,
    ) {}

    public function requiredCount(): int
    {
        return count(array_filter($this->courses, fn (array $row): bool => $row['required']));
    }

    /**
     * Required courses held with a training that has not expired.
     */
    public function heldCount(): int
    {
        return count(array_filter($this->courses, fn (array $row): bool => $row['required'] && ! $row['standing']->isProblem()));
    }

    public function trainingStanding(): EmployeeStanding
    {
        return EmployeeStanding::worst(array_map(
            fn (array $row): EmployeeStanding => $row['standing'],
            array_filter($this->courses, fn (array $row): bool => $row['required']),
        ));
    }

    /**
     * The health certificate or a required course expires within the alert window.
     */
    public function hasExpiring(): bool
    {
        return $this->certificateStanding === EmployeeStanding::Expiring
            || $this->trainingStandings()->contains(EmployeeStanding::Expiring);
    }

    /**
     * @return Collection<int, EmployeeStanding>
     */
    private function trainingStandings(): Collection
    {
        return collect($this->courses)->filter(fn (array $row): bool => $row['required'])->map(fn (array $row): EmployeeStanding => $row['standing'])->values();
    }

    public function missesTraining(): bool
    {
        return $this->trainingStanding()->isProblem();
    }

    /**
     * «غير مسموح بالتعامل مع الغذاء»: a food handler without a valid health certificate (a warning only).
     */
    public function foodBlocked(): bool
    {
        return $this->employee->handles_food && $this->certificateStanding->isProblem();
    }

    /**
     * @return array{course: TrainingCourse, required: bool, training: EmployeeTraining|null, standing: EmployeeStanding}|null
     */
    public function course(int $courseId): ?array
    {
        return $this->courses[$courseId] ?? null;
    }

    public function holdsValid(TrainingCourse $course): bool
    {
        $row = $this->courses[$course->id] ?? null;

        return $row !== null && $row['training'] !== null && ! $row['standing']->isProblem();
    }
}
