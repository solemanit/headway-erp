<?php

namespace Tests\Unit\Attendance;

use App\Enums\EmployeeAttendanceStatus;
use App\Enums\StudentAttendanceStatus;
use App\Services\Attendance\AttendanceSummary;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceSummaryTest extends TestCase
{
    /** @return array<string, array{int, int, float|null}> */
    public static function percentages(): array
    {
        return [
            'nothing marked' => [0, 0, null],
            'negative marked' => [0, -1, null],
            'all attended' => [12, 12, 100.0],
            'none attended' => [0, 5, 0.0],
            'two of three' => [2, 3, 66.67],
            'one of three' => [1, 3, 33.33],
            'one of eight' => [1, 8, 12.5],
        ];
    }

    #[DataProvider('percentages')]
    public function test_percentage_is_rounded_to_two_decimals(int $attended, int $marked, ?float $expected): void
    {
        $this->assertSame($expected, AttendanceSummary::percentage($attended, $marked));
    }

    public function test_student_totals_count_late_as_attended_and_excused_as_marked(): void
    {
        $totals = AttendanceSummary::studentTotals([
            StudentAttendanceStatus::Present,
            'present',
            StudentAttendanceStatus::Late,
            'absent',
            StudentAttendanceStatus::Excused,
            null,
            'unknown',
        ]);

        $this->assertSame(['present' => 2, 'absent' => 1, 'late' => 1, 'excused' => 1, 'marked' => 5, 'percentage' => 60.0], $totals);
    }

    public function test_student_totals_of_nothing(): void
    {
        $this->assertSame(
            ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'marked' => 0, 'percentage' => null],
            AttendanceSummary::studentTotals([]),
        );
    }

    public function test_student_totals_accept_a_date_keyed_map(): void
    {
        $totals = AttendanceSummary::studentTotals(['2026-12-01' => 'present', '2026-12-02' => 'absent']);

        $this->assertSame(2, $totals['marked']);
        $this->assertSame(50.0, $totals['percentage']);
    }

    public function test_percentage_is_added_to_grouped_counts(): void
    {
        $this->assertSame(
            ['present' => 3, 'absent' => 1, 'late' => 0, 'excused' => 0, 'marked' => 4, 'percentage' => 75.0],
            AttendanceSummary::withStudentPercentage(['present' => 3, 'absent' => 1, 'ignored' => 9]),
        );
    }

    public function test_employee_totals(): void
    {
        $totals = AttendanceSummary::employeeTotals([
            EmployeeAttendanceStatus::Present,
            'present',
            EmployeeAttendanceStatus::HalfDay,
            'leave',
            EmployeeAttendanceStatus::Holiday,
            null,
        ]);

        $this->assertSame(['present' => 2, 'absent' => 0, 'late' => 0, 'half_day' => 1, 'leave' => 1, 'holiday' => 1, 'marked' => 5], $totals);
    }
}
