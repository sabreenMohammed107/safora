<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kind of job an employee does; together with «handles food» and «food safety officer» it decides
 * which training courses the employee needs (TrainingAudience).
 */
enum EmployeeCategory: string
{
    case FoodHandler = 'food_handler';
    case Supervisor = 'supervisor';
    case Administrative = 'administrative';
    case Other = 'other';

    public function label(): string
    {
        return __('employees.categories.'.$this->value);
    }
}
