<?php

namespace Database\Factories;

use App\Enums\StudentAttendanceStatus;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\StudentAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Attendance of a newly enrolled student in a running batch, on a distinct
 * past date (unique per batch, student and date).
 *
 * @extends Factory<StudentAttendance>
 */
class StudentAttendanceFactory extends Factory
{
    public function definition(): array
    {
        $status = fake()->randomElement([
            ...array_fill(0, 15, StudentAttendanceStatus::Present),
            StudentAttendanceStatus::Late, StudentAttendanceStatus::Late,
            StudentAttendanceStatus::Absent, StudentAttendanceStatus::Absent,
            StudentAttendanceStatus::Excused,
        ]);

        return [
            'batch_id' => Batch::factory()->running(),
            'enrollment_id' => fn (array $attributes) => Enrollment::factory()
                ->forBatch(Batch::query()->whereKey($attributes['batch_id'])->firstOrFail())->create()->getKey(),
            'student_id' => fn (array $attributes) => Enrollment::query()->whereKey($attributes['enrollment_id'])->value('student_id'),
            'attendance_date' => now()->subDays(fake()->unique()->numberBetween(0, 365))->toDateString(),
            'status' => $status,
            'remarks' => self::remarksFor($status),
            'recorded_by' => User::factory(),
        ];
    }

    /** Attendance of an existing enrollment (its batch and student). */
    public function forEnrollment(Enrollment $enrollment): static
    {
        return $this->state([
            'batch_id' => $enrollment->batch_id,
            'enrollment_id' => $enrollment->getKey(),
            'student_id' => $enrollment->student_id,
        ]);
    }

    public function present(): static
    {
        return $this->state(['status' => StudentAttendanceStatus::Present, 'remarks' => null]);
    }

    public function absent(): static
    {
        return $this->state(['status' => StudentAttendanceStatus::Absent, 'remarks' => self::remarksFor(StudentAttendanceStatus::Absent)]);
    }

    public function late(): static
    {
        return $this->state(['status' => StudentAttendanceStatus::Late, 'remarks' => self::remarksFor(StudentAttendanceStatus::Late)]);
    }

    private static function remarksFor(StudentAttendanceStatus $status): ?string
    {
        return match ($status) {
            StudentAttendanceStatus::Present => null,
            StudentAttendanceStatus::Late => fake()->randomElement(['Traffic jam at Mirpur 10.', 'Bus delay from Gazipur.', 'Arrived 20 minutes late.']),
            StudentAttendanceStatus::Absent => fake()->randomElement([null, 'Not reachable by phone.', 'Informed sickness later.']),
            StudentAttendanceStatus::Excused => fake()->randomElement(['University exam.', 'Family program (informed in advance).']),
        };
    }
}
