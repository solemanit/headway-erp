<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Database\Factories\Concerns\GeneratesBangladeshiData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Student codes use the HIT-{Y}-50000…99999 range so they never collide with
 * codes issued by DocumentNumberService in the same test.
 *
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    use GeneratesBangladeshiData;

    public function definition(): array
    {
        $gender = $this->bdGender();
        $name = $this->bdName($gender);
        $familyName = fake()->randomElement(self::BD_SURNAMES);
        $fatherName = $this->bdMaleName($familyName);
        $registeredAt = fake()->dateTimeBetween('-1 year', 'now');

        return [
            'student_code' => 'HIT-'.$registeredAt->format('Y').'-'.fake()->unique()->numberBetween(50000, 99999),
            'name' => $name,
            'father_name' => $fatherName,
            'mother_name' => $this->bdFemaleName(),
            'phone' => $this->bdPhone(),
            'alt_phone' => fake()->boolean(40) ? $this->bdPhone() : null,
            'email' => fake()->boolean(85) ? $this->bdEmail($name) : null,
            'gender' => $gender,
            'date_of_birth' => fake()->dateTimeBetween('-35 years', '-16 years')->format('Y-m-d'),
            'present_address' => $this->bdAddress(),
            'permanent_address' => $this->bdPermanentAddress(),
            'photo_path' => null,
            'emergency_contact_name' => $fatherName,
            'emergency_contact_phone' => $this->bdPhone(),
            'emergency_contact_relation' => 'Father',
            'registration_date' => $registeredAt->format('Y-m-d'),
            'status' => StudentStatus::Active,
            'notes' => null,
        ];
    }

    public function male(): static
    {
        return $this->state(fn () => ['gender' => Gender::Male, 'name' => $this->bdMaleName()]);
    }

    public function female(): static
    {
        return $this->state(fn () => ['gender' => Gender::Female, 'name' => $this->bdFemaleName()]);
    }

    public function withEmail(): static
    {
        return $this->state(fn (array $attributes) => ['email' => $this->bdEmail($attributes['name'])]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => StudentStatus::Inactive]);
    }

    public function suspended(): static
    {
        return $this->state(['status' => StudentStatus::Suspended]);
    }

    public function graduated(): static
    {
        return $this->state(['status' => StudentStatus::Graduated]);
    }
}
