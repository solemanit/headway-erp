<?php

namespace App\Services\Attendance;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Attendance older than EDITABLE_DAYS days is locked: only users holding
 * attendance.manage may record or change it (docs/ARCHITECTURE.md §5.2).
 *
 * With today = 15 Dec, attendance of 8 Dec (7 days ago) is still editable and
 * attendance of 7 Dec is locked.
 */
final class AttendanceLock
{
    public const int EDITABLE_DAYS = 7;

    public static function isLocked(CarbonInterface $date, ?CarbonInterface $today = null): bool
    {
        return CarbonImmutable::instance($date)->startOfDay()->lt(self::earliestEditableDate($today));
    }

    /** The oldest date that can still be recorded without attendance.manage. */
    public static function earliestEditableDate(?CarbonInterface $today = null): CarbonImmutable
    {
        $today = $today !== null ? CarbonImmutable::instance($today) : CarbonImmutable::today();

        return $today->startOfDay()->subDays(self::EDITABLE_DAYS);
    }
}
