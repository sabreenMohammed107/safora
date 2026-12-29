<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\EmployeeHealthCertificateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A health certificate of an employee: number, issuer, dates and a scan on the private disk. No medical
 * details are kept. A renewal is a new row; the one that runs the longest counts.
 */
#[Fillable([
    'client_id', 'employee_id', 'number', 'issuer', 'issued_on', 'expires_on', 'file_path', 'file_name',
    'file_mime', 'notes', 'alert_stage',
])]
class EmployeeHealthCertificate extends Model
{
    /** @use HasFactory<EmployeeHealthCertificateFactory> */
    use HasFactory;

    public const string DISK = 'local';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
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
}
