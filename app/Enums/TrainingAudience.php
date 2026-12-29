<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Employee;

/**
 * Who must hold a training course. `Optional` courses are recorded but never counted as missing.
 */
enum TrainingAudience: string
{
    case Optional = 'optional';
    case Everyone = 'everyone';
    case FoodHandlers = 'food_handlers';
    case Supervisors = 'supervisors';
    case FoodSafetyOfficers = 'food_safety_officers';

    public function label(): string
    {
        return __('employees.audiences.'.$this->value);
    }

    public function requires(Employee $employee): bool
    {
        return match ($this) {
            self::Optional => false,
            self::Everyone => true,
            self::FoodHandlers => $employee->handles_food,
            self::Supervisors => $employee->category === EmployeeCategory::Supervisor,
            self::FoodSafetyOfficers => $employee->is_food_safety_officer,
        };
    }
}
