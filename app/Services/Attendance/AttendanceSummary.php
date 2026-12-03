<?php

namespace App\Services\Attendance;

use App\Enums\EmployeeAttendanceStatus;
use App\Enums\StudentAttendanceStatus;
use BackedEnum;

/**
 * Pure attendance arithmetic shared by sheets, monthly registers, batch
 * student lists and exports.
 *
 * Student attendance % = (present + late) / marked days × 100, rounded to two
 * decimals; null when no day has been marked. Excused days count as marked.
 */
final class AttendanceSummary
{
    /** Student statuses that count as attended. */
    public const array ATTENDED_STUDENT_STATUSES = [StudentAttendanceStatus::Present, StudentAttendanceStatus::Late];

    public static function percentage(int $attended, int $marked): ?float
    {
        if ($marked <= 0) {
            return null;
        }

        return round($attended * 100 / $marked, 2);
    }

    /**
     * @param  iterable<StudentAttendanceStatus|string|null>  $statuses  one entry per marked day (nulls are ignored)
     * @return array{present: int, absent: int, late: int, excused: int, marked: int, percentage: float|null}
     */
    public static function studentTotals(iterable $statuses): array
    {
        $counts = self::count($statuses, StudentAttendanceStatus::values());

        return self::withStudentPercentage($counts);
    }

    /**
     * Adds `marked` and `percentage` to per-status student counts.
     *
     * @param  array<string, int>  $counts  status value => count
     * @return array{present: int, absent: int, late: int, excused: int, marked: int, percentage: float|null}
     */
    public static function withStudentPercentage(array $counts): array
    {
        $totals = [];
        foreach (StudentAttendanceStatus::values() as $status) {
            $totals[$status] = (int) ($counts[$status] ?? 0);
        }

        $marked = array_sum($totals);
        $attended = $totals[StudentAttendanceStatus::Present->value] + $totals[StudentAttendanceStatus::Late->value];

        /** @var array{present: int, absent: int, late: int, excused: int} $totals */
        return [...$totals, 'marked' => $marked, 'percentage' => self::percentage($attended, $marked)];
    }

    /**
     * @param  iterable<EmployeeAttendanceStatus|string|null>  $statuses
     * @return array{present: int, absent: int, late: int, half_day: int, leave: int, holiday: int, marked: int}
     */
    public static function employeeTotals(iterable $statuses): array
    {
        $totals = self::count($statuses, EmployeeAttendanceStatus::values());

        /** @var array{present: int, absent: int, late: int, half_day: int, leave: int, holiday: int} $totals */
        return [...$totals, 'marked' => array_sum($totals)];
    }

    /**
     * @param  iterable<BackedEnum|string|null>  $statuses
     * @param  list<string>  $keys
     * @return array<string, int>
     */
    private static function count(iterable $statuses, array $keys): array
    {
        $counts = array_fill_keys($keys, 0);

        foreach ($statuses as $status) {
            $value = $status instanceof BackedEnum ? (string) $status->value : $status;
            if (is_string($value) && array_key_exists($value, $counts)) {
                $counts[$value]++;
            }
        }

        return $counts;
    }
}
