<?php

namespace App\Services\Attendance;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Calendar helpers for attendance registers. Weekdays use the batch
 * class_days codes (sat, sun, mon, tue, wed, thu, fri — the Bangladeshi week
 * starts on Saturday).
 */
final class AttendanceCalendar
{
    /** Batch class-day codes in week order (Saturday first). */
    public const array WEEKDAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    /** Carbon dayOfWeek (0 = Sunday) => class-day code. */
    private const array DAY_OF_WEEK = [0 => 'sun', 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat'];

    public static function weekday(CarbonInterface $date): string
    {
        return self::DAY_OF_WEEK[$date->dayOfWeek];
    }

    /** Parses "YYYY-MM" into the first day of that month. */
    public static function parseMonth(string $month): CarbonImmutable
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            throw new InvalidArgumentException("Invalid month [{$month}]; expected YYYY-MM.");
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01');
    }

    /**
     * Whether the date is a scheduled class day of a batch: its weekday is one
     * of the class days and it falls inside the batch's start/end dates (when
     * set). A batch without class days has no fixed schedule (null).
     *
     * @param  list<string>|null  $classDays
     */
    public static function isClassDay(CarbonInterface $date, ?array $classDays, ?CarbonInterface $startDate = null, ?CarbonInterface $endDate = null): ?bool
    {
        if (! self::isWithinSchedule($date, $startDate, $endDate)) {
            return false;
        }

        if ($classDays === null || $classDays === []) {
            return null;
        }

        return in_array(self::weekday($date), $classDays, true);
    }

    public static function isWithinSchedule(CarbonInterface $date, ?CarbonInterface $startDate, ?CarbonInterface $endDate): bool
    {
        $day = $date->format('Y-m-d');

        return ($startDate === null || $day >= $startDate->format('Y-m-d'))
            && ($endDate === null || $day <= $endDate->format('Y-m-d'));
    }

    /**
     * Every day of the month with its weekday and schedule flags.
     *
     * @param  list<string>|null  $classDays  null/empty = no fixed schedule (is_class_day null)
     * @return list<array{date: string, day: int, weekday: string, is_class_day: bool|null, is_within_schedule: bool, is_future: bool}>
     */
    public static function monthDays(
        CarbonInterface $month,
        ?array $classDays = null,
        ?CarbonInterface $startDate = null,
        ?CarbonInterface $endDate = null,
        ?CarbonInterface $today = null,
    ): array {
        $first = CarbonImmutable::instance($month)->startOfMonth()->startOfDay();
        $todayString = ($today !== null ? CarbonImmutable::instance($today) : CarbonImmutable::today())->format('Y-m-d');

        $days = [];
        for ($date = $first; $date->month === $first->month; $date = $date->addDay()) {
            $days[] = [
                'date' => $date->format('Y-m-d'),
                'day' => $date->day,
                'weekday' => self::weekday($date),
                'is_class_day' => self::isClassDay($date, $classDays, $startDate, $endDate),
                'is_within_schedule' => self::isWithinSchedule($date, $startDate, $endDate),
                'is_future' => $date->format('Y-m-d') > $todayString,
            ];
        }

        return $days;
    }
}
