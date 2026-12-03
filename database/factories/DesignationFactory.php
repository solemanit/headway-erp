<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Designation;
use Database\Factories\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Designation>
 */
class DesignationFactory extends Factory
{
    use GeneratesBangladeshiData;

    private const array TITLES = [
        'Managing Director', 'Branch Manager', 'Administrative Officer', 'Office Assistant', 'Head of Academics',
        'Course Coordinator', 'Senior Instructor', 'Instructor', 'Junior Instructor', 'Lab Assistant',
        'Finance Manager', 'Senior Accountant', 'Accountant', 'Accounts Officer', 'Cashier',
        'Admission Manager', 'Admission Officer', 'Student Counselor', 'Front Desk Executive', 'IT Support Engineer',
        'Network Administrator', 'Lab Technician', 'Marketing Executive', 'Digital Marketing Specialist',
        'HR Executive', 'Placement Officer', 'Exam Controller', 'Content Developer', 'Graphic Designer',
        'Customer Care Executive', 'Driver', 'Security Guard', 'Office Peon', 'Receptionist', 'Data Entry Operator',
    ];

    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => $this->uniqueFromPool(self::TITLES),
            'description' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
