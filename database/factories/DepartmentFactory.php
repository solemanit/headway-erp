<?php

namespace Database\Factories;

use App\Models\Department;
use Database\Factories\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Branch-level departments ("Admission - Uttara Branch"); never collides with
 * the institute-wide names seeded by DepartmentSeeder.
 *
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    use GeneratesBangladeshiData;

    private const array NAMES = [
        'Administration', 'Academic', 'Accounts & Finance', 'Admission', 'IT Support', 'Marketing',
        'Human Resources', 'Student Affairs', 'Operations', 'Quality Assurance', 'Training & Development',
        'Placement Cell', 'Examination Control', 'Front Desk', 'Procurement',
    ];

    private const array BRANCHES = ['Dhanmondi', 'Uttara', 'Mirpur', 'Mohammadpur', 'Motijheel', 'Gulshan', 'Chattogram', 'Sylhet'];

    public function definition(): array
    {
        $pool = [];
        foreach (self::NAMES as $name) {
            foreach (self::BRANCHES as $branch) {
                $pool[] = "{$name} - {$branch} Branch";
            }
        }

        $name = $this->uniqueFromPool($pool);

        return [
            'name' => $name,
            'code' => 'DPT-'.fake()->unique()->numberBetween(100, 99999),
            'description' => "{$name} team of Headway IT.",
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
