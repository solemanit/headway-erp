<?php

namespace Database\Factories;

use App\Enums\EmploymentStatus;
use App\Enums\EmploymentType;
use App\Enums\SalaryType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use App\Support\Money;
use Database\Factories\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Employee codes use the EMP-5000…EMP-9999 range so they never collide with
 * codes issued by DocumentNumberService in the same test.
 *
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    use GeneratesBangladeshiData;

    public function definition(): array
    {
        $gender = $this->bdGender();
        $name = $this->bdName($gender);

        return [
            'employee_code' => 'EMP-'.fake()->unique()->numberBetween(5000, 9999),
            'user_id' => null,
            'department_id' => Department::factory(),
            'designation_id' => fn (array $attributes) => $attributes['department_id'] === null
                ? null
                : Designation::factory()->create(['department_id' => $attributes['department_id']])->getKey(),
            'name' => $name,
            'email' => $this->bdEmail($name),
            'phone' => $this->bdPhone(),
            'gender' => $gender,
            'date_of_birth' => fake()->dateTimeBetween('-50 years', '-22 years')->format('Y-m-d'),
            'national_id' => $this->bdNationalId(),
            'address' => $this->bdAddress(),
            'photo_path' => null,
            'joining_date' => fake()->dateTimeBetween('-6 years', '-1 month')->format('Y-m-d'),
            'employment_type' => fake()->randomElement([EmploymentType::FullTime, EmploymentType::FullTime, EmploymentType::FullTime, EmploymentType::PartTime, EmploymentType::Contract]),
            'employment_status' => EmploymentStatus::Active,
            'is_instructor' => false,
            'salary_type' => SalaryType::Monthly,
            'basic_salary' => Money::of(fake()->numberBetween(36, 180) * 500),
            'bank_name' => fake()->randomElement(self::BD_BANKS),
            'bank_account_no' => fake()->numerify('#############'),
            'notes' => null,
        ];
    }

    public function instructor(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_instructor' => true,
            'employment_type' => fake()->randomElement([EmploymentType::FullTime, EmploymentType::PartTime, EmploymentType::Visiting]),
            'designation_id' => fn (array $attributes) => $attributes['department_id'] === null
                ? null
                : Designation::factory()->create([
                    'department_id' => $attributes['department_id'],
                    'name' => $this->uniqueFromPool(self::instructorTitles()),
                ])->getKey(),
        ]);
    }

    /** Linked to a login account with the same name and email. */
    public function withUser(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => User::factory()->state(fn () => [
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'phone' => $attributes['phone'],
            ]),
        ]);
    }

    public function resigned(): static
    {
        return $this->state(['employment_status' => EmploymentStatus::Resigned]);
    }

    public function onLeave(): static
    {
        return $this->state(['employment_status' => EmploymentStatus::OnLeave]);
    }

    /** @return list<string> e.g. "Senior Instructor (Networking)" */
    private static function instructorTitles(): array
    {
        $titles = [];
        foreach (['Instructor', 'Senior Instructor', 'Junior Instructor', 'Lead Instructor', 'Guest Instructor'] as $title) {
            foreach (['Web Development', 'Graphic Design', 'Digital Marketing', 'Networking', 'Programming', 'Office Applications', 'Cyber Security', 'Video Editing'] as $subject) {
                $titles[] = "{$title} ({$subject})";
            }
        }

        return $titles;
    }
}
