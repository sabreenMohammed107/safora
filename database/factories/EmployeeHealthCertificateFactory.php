<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeHealthCertificate>
 */
class EmployeeHealthCertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'client_id' => fn (array $attributes): int => Employee::query()->findOrFail($attributes['employee_id'])->client_id,
            'number' => fake()->numerify('HC-#######'),
            'issuer' => 'أمانة منطقة الرياض',
            'issued_on' => today()->subMonths(6),
            'expires_on' => today()->addMonths(6),
        ];
    }

    public function expiringIn(int $days): static
    {
        return $this->state(fn (): array => ['expires_on' => today()->addDays($days)]);
    }
}
