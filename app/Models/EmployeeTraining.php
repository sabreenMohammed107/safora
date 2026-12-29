<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\EmployeeTrainingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A training an employee attended: course, date, provider, certificate and result, with an optional file
 * on the private disk. `expires_on` defaults to the date plus the course's validity. Records made by one
 * group session share a `session_code`. Only a passed training counts toward the requirements.
 */
#[Fillable([
    'client_id', 'employee_id', 'training_course_id', 'trained_on', 'provider', 'trainer', 'certificate_number',
    'result', 'score', 'expires_on', 'file_path', 'file_name', 'file_mime', 'session_code', 'notes', 'alert_stage',
])]
class EmployeeTraining extends Model
{
    /** @use HasFactory<EmployeeTrainingFactory> */
    use HasFactory;

    public const string DISK = 'local';

    public const array RESULTS = ['passed', 'failed', 'attended'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'result' => 'passed',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trained_on' => 'date',
            'expires_on' => 'date',
            'alert_stage' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<TrainingCourse, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(TrainingCourse::class, 'training_course_id');
    }

    public function counts(): bool
    {
        return $this->result !== 'failed';
    }
}
