<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\AttendanceLock;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceLockTest extends TestCase
{
    /** @return array<string, array{string, bool}> */
    public static function dates(): array
    {
        return [
            'today' => ['2026-12-15 00:00:00', false],
            'yesterday' => ['2026-12-14 00:00:00', false],
            'exactly seven days ago' => ['2026-12-08 00:00:00', false],
            'seven days ago, late evening' => ['2026-12-08 23:59:59', false],
            'eight days ago' => ['2026-12-07 23:59:59', true],
            'last month' => ['2026-11-15 00:00:00', true],
            'future' => ['2026-12-20 00:00:00', false],
        ];
    }

    #[DataProvider('dates')]
    public function test_attendance_older_than_seven_days_is_locked(string $date, bool $locked): void
    {
        $today = CarbonImmutable::parse('2026-12-15 16:30:00');

        $this->assertSame($locked, AttendanceLock::isLocked(CarbonImmutable::parse($date), $today));
    }

    public function test_earliest_editable_date(): void
    {
        $this->assertSame('2026-12-08 00:00:00', AttendanceLock::earliestEditableDate(CarbonImmutable::parse('2026-12-15 09:00:00'))->toDateTimeString());
        $this->assertSame('2026-02-26 00:00:00', AttendanceLock::earliestEditableDate(CarbonImmutable::parse('2026-03-05'))->toDateTimeString());
    }

    public function test_today_defaults_to_the_current_date(): void
    {
        CarbonImmutable::setTestNow('2026-12-15 10:00:00');

        try {
            $this->assertFalse(AttendanceLock::isLocked(CarbonImmutable::parse('2026-12-08')));
            $this->assertTrue(AttendanceLock::isLocked(CarbonImmutable::parse('2026-12-07')));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
