<?php

namespace Database\Factories;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Upcoming batch with an instructor by default.
 *
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    /** @var list<array{0: string, 1: list<string>, 2: string, 3: string}> label, days, start, end */
    private const array SCHEDULES = [
        ['Morning', ['sat', 'mon', 'wed'], '09:00:00', '11:00:00'],
        ['Day', ['sun', 'tue', 'thu'], '11:30:00', '13:30:00'],
        ['Afternoon', ['sat', 'mon', 'wed'], '15:00:00', '17:00:00'],
        ['Evening', ['sun', 'tue', 'thu'], '18:30:00', '20:30:00'],
        ['Friday Special', ['fri'], '09:00:00', '13:00:00'],
        ['Weekend', ['fri', 'sat'], '15:00:00', '18:00:00'],
    ];

    public function definition(): array
    {
        [$label, $days, $start, $end] = fake()->randomElement(self::SCHEDULES);
        $number = fake()->unique()->numberBetween(1000, 99999);
        $startDate = now()->addDays(fake()->numberBetween(5, 30))->startOfDay();

        return [
            'code' => 'B'.now()->format('y').'-'.$number,
            'name' => "{$label} Batch {$number}",
            'course_id' => Course::factory(),
            'instructor_id' => Employee::factory()->instructor(),
            'start_date' => $startDate->toDateString(),
            'end_date' => $startDate->addMonths(fake()->numberBetween(2, 6))->toDateString(),
            'class_days' => $days,
            'start_time' => $start,
            'end_time' => $end,
            'room' => fake()->randomElement(['Lab 1', 'Lab 2', 'Lab 3', 'Room 301', 'Room 402', 'Computer Lab A']),
            'capacity' => fake()->randomElement([20, 25, 30, 35, 40]),
            'status' => BatchStatus::Upcoming,
            'notes' => null,
        ];
    }

    public function upcoming(): static
    {
        return $this->state(['status' => BatchStatus::Upcoming]);
    }

    public function running(): static
    {
        return $this->state(function () {
            $start = now()->subDays(fake()->numberBetween(7, 45))->startOfDay();

            return [
                'status' => BatchStatus::Running,
                'start_date' => $start->toDateString(),
                'end_date' => $start->addMonths(fake()->numberBetween(3, 6))->toDateString(),
            ];
        });
    }

    public function completed(): static
    {
        return $this->state(function () {
            $start = now()->subMonths(fake()->numberBetween(5, 12))->startOfDay();

            return [
                'status' => BatchStatus::Completed,
                'start_date' => $start->toDateString(),
                'end_date' => $start->addMonths(4)->toDateString(),
            ];
        });
    }

    public function cancelled(): static
    {
        return $this->state(['status' => BatchStatus::Cancelled]);
    }

    /**
     * A batch whose every seat is taken by an active enrollment. Capacity
     * defaults to 3 (kept small because each seat creates an enrollment).
     */
    public function full(int $capacity = 3): static
    {
        return $this->state(['capacity' => $capacity])
            ->afterCreating(function (Batch $batch): void {
                $missing = $batch->capacity - $batch->activeEnrollments()->count();
                if ($missing > 0) {
                    Enrollment::factory()->count($missing)->forBatch($batch)->create();
                }
            });
    }
}
