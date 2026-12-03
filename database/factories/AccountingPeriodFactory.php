<?php

namespace Database\Factories;

use App\Enums\PeriodStatus;
use App\Models\AccountingPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Monthly period. By default a distinct historical month (2015–2024) so that it
 * never clashes with periods created for current-dated entries; use forDate()
 * or forMonth() for a specific month. The fiscal year starts in July
 * (setting financial_year_start_month default 7), e.g. Dec 2026 → "2026-2027".
 *
 * @extends Factory<AccountingPeriod>
 */
class AccountingPeriodFactory extends Factory
{
    public function definition(): array
    {
        $offset = fake()->unique()->numberBetween(0, 119);

        return self::attributesForMonth(CarbonImmutable::create(2015, 1, 1)->addMonths($offset));
    }

    public function forDate(CarbonInterface|string $date): static
    {
        return $this->state(fn () => self::attributesForMonth(CarbonImmutable::parse($date)));
    }

    public function forMonth(int $year, int $month): static
    {
        return $this->state(fn () => self::attributesForMonth(CarbonImmutable::create($year, $month, 1)));
    }

    public function closed(): static
    {
        return $this->state(fn () => [
            'status' => PeriodStatus::Closed,
            'closed_by' => User::factory(),
            'closed_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function attributesForMonth(CarbonInterface $date, int $fiscalYearStartMonth = 7): array
    {
        $start = CarbonImmutable::parse($date)->startOfMonth();
        $fiscalStartYear = $start->month >= $fiscalYearStartMonth ? $start->year : $start->year - 1;

        return [
            'name' => $start->format('M Y'),
            'fiscal_year' => $fiscalYearStartMonth === 1 ? (string) $start->year : $fiscalStartYear.'-'.($fiscalStartYear + 1),
            'start_date' => $start->toDateString(),
            'end_date' => $start->endOfMonth()->toDateString(),
            'status' => PeriodStatus::Open,
            'closed_by' => null,
            'closed_at' => null,
        ];
    }
}
