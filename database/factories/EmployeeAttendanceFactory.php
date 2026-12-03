<?php

namespace Database\Factories;

use App\Enums\EmployeeAttendanceStatus;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Attendance on a distinct past date (unique per employee and date). Check-in /
 * check-out times are set only for statuses where the employee came in.
 *
 * @extends Factory<EmployeeAttendance>
 */
class EmployeeAttendanceFactory extends Factory
{
    public function definition(): array
    {
        $status = fake()->randomElement([
            ...array_fill(0, 14, EmployeeAttendanceStatus::Present),
            EmployeeAttendanceStatus::Late, EmployeeAttendanceStatus::Late,
            EmployeeAttendanceStatus::HalfDay, EmployeeAttendanceStatus::Leave,
            EmployeeAttendanceStatus::Absent,
        ]);

        return [
            'employee_id' => Employee::factory(),
            'attendance_date' => now()->subDays(fake()->unique()->numberBetween(0, 365))->toDateString(),
            ...self::attributesFor($status),
            'recorded_by' => User::factory(),
        ];
    }

    public function status(EmployeeAttendanceStatus $status): static
    {
        return $this->state(fn () => self::attributesFor($status));
    }

    public function present(): static
    {
        return $this->status(EmployeeAttendanceStatus::Present);
    }

    public function absent(): static
    {
        return $this->status(EmployeeAttendanceStatus::Absent);
    }

    /** @return array{status: EmployeeAttendanceStatus, check_in: string|null, check_out: string|null, remarks: string|null} */
    private static function attributesFor(EmployeeAttendanceStatus $status): array
    {
        return match ($status) {
            EmployeeAttendanceStatus::Present => [
                'status' => $status,
                'check_in' => sprintf('08:%02d:00', fake()->numberBetween(45, 59)),
                'check_out' => sprintf('17:%02d:00', fake()->numberBetween(0, 40)),
                'remarks' => null,
            ],
            EmployeeAttendanceStatus::Late => [
                'status' => $status,
                'check_in' => sprintf('09:%02d:00', fake()->numberBetween(20, 59)),
                'check_out' => sprintf('17:%02d:00', fake()->numberBetween(30, 59)),
                'remarks' => 'Traffic congestion on the way to office.',
            ],
            EmployeeAttendanceStatus::HalfDay => [
                'status' => $status,
                'check_in' => '09:00:00',
                'check_out' => '13:00:00',
                'remarks' => 'Left after lunch with permission.',
            ],
            EmployeeAttendanceStatus::Leave => ['status' => $status, 'check_in' => null, 'check_out' => null, 'remarks' => 'Casual leave approved.'],
            EmployeeAttendanceStatus::Holiday => ['status' => $status, 'check_in' => null, 'check_out' => null, 'remarks' => 'Public holiday.'],
            EmployeeAttendanceStatus::Absent => ['status' => $status, 'check_in' => null, 'check_out' => null, 'remarks' => null],
        };
    }
}
