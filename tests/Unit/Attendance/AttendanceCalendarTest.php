<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\AttendanceCalendar;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceCalendarTest extends TestCase
{
    private static function date(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date);
    }

    public function test_weekday_codes(): void
    {
        // 12 Dec 2026 is a Saturday.
        $codes = [];
        for ($day = 12; $day <= 18; $day++) {
            $codes[] = AttendanceCalendar::weekday(self::date("2026-12-{$day}"));
        }

        $this->assertSame(AttendanceCalendar::WEEKDAYS, $codes);
    }

    public function test_month_is_parsed_to_its_first_day(): void
    {
        $this->assertSame('2026-02-01', AttendanceCalendar::parseMonth('2026-02')->toDateString());
    }

    /** @return array<string, array{string}> */
    public static function invalidMonths(): array
    {
        return [
            'month 13' => ['2026-13'],
            'month 00' => ['2026-00'],
            'no padding' => ['2026-2'],
            'full date' => ['2026-02-01'],
            'name' => ['February'],
        ];
    }

    #[DataProvider('invalidMonths')]
    public function test_invalid_months_are_rejected(string $month): void
    {
        $this->expectException(InvalidArgumentException::class);

        AttendanceCalendar::parseMonth($month);
    }

    public function test_class_day_follows_the_weekdays_and_the_batch_dates(): void
    {
        $days = ['sat', 'mon', 'wed'];
        $start = self::date('2026-12-05');
        $end = self::date('2026-12-21');

        $this->assertTrue(AttendanceCalendar::isClassDay(self::date('2026-12-14'), $days, $start, $end));
        $this->assertFalse(AttendanceCalendar::isClassDay(self::date('2026-12-15'), $days, $start, $end));
        $this->assertTrue(AttendanceCalendar::isClassDay(self::date('2026-12-05'), $days, $start, $end), 'start date is inclusive');
        $this->assertTrue(AttendanceCalendar::isClassDay(self::date('2026-12-21'), $days, $start, $end), 'end date is inclusive');
        $this->assertFalse(AttendanceCalendar::isClassDay(self::date('2026-12-02'), $days, $start, $end), 'before the start');
        $this->assertFalse(AttendanceCalendar::isClassDay(self::date('2026-12-23'), $days, $start, $end), 'after the end');
        $this->assertNull(AttendanceCalendar::isClassDay(self::date('2026-12-14'), [], $start, $end), 'no fixed class days');
        $this->assertNull(AttendanceCalendar::isClassDay(self::date('2026-12-14'), null));
        $this->assertFalse(AttendanceCalendar::isClassDay(self::date('2026-12-30'), null, $start, $end));
    }

    public function test_within_schedule_with_open_ended_dates(): void
    {
        $date = self::date('2026-12-14');

        $this->assertTrue(AttendanceCalendar::isWithinSchedule($date, null, null));
        $this->assertTrue(AttendanceCalendar::isWithinSchedule($date, self::date('2026-12-14'), null));
        $this->assertFalse(AttendanceCalendar::isWithinSchedule($date, self::date('2026-12-15'), null));
        $this->assertTrue(AttendanceCalendar::isWithinSchedule($date, null, self::date('2026-12-14')));
        $this->assertFalse(AttendanceCalendar::isWithinSchedule($date, null, self::date('2026-12-13')));
    }

    public function test_month_days_carry_schedule_and_future_flags(): void
    {
        $days = AttendanceCalendar::monthDays(
            self::date('2026-02-17'),
            ['sun', 'tue', 'thu'],
            self::date('2026-02-03'),
            null,
            self::date('2026-02-10'),
        );

        $this->assertCount(28, $days);
        $this->assertSame([
            'date' => '2026-02-01', 'day' => 1, 'weekday' => 'sun', 'is_class_day' => false, 'is_within_schedule' => false, 'is_future' => false,
        ], $days[0]);
        $this->assertSame([
            'date' => '2026-02-03', 'day' => 3, 'weekday' => 'tue', 'is_class_day' => true, 'is_within_schedule' => true, 'is_future' => false,
        ], $days[2]);
        $this->assertFalse($days[9]['is_future'], 'today is not in the future');
        $this->assertTrue($days[10]['is_future']);
        $this->assertSame('2026-02-28', $days[27]['date']);
        $this->assertCount(11, array_filter($days, fn (array $day) => $day['is_class_day'] === true));
    }

    public function test_month_days_without_a_schedule(): void
    {
        $days = AttendanceCalendar::monthDays(self::date('2028-02-01'), today: self::date('2026-12-15'));

        $this->assertCount(29, $days, 'leap year');
        $this->assertNull($days[0]['is_class_day']);
        $this->assertTrue($days[0]['is_within_schedule']);
        $this->assertTrue($days[0]['is_future']);
    }
}
