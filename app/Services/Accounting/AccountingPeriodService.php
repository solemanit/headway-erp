<?php

namespace App\Services\Accounting;

use App\Enums\JournalStatus;
use App\Enums\PeriodStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AccountingPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Monthly accounting periods (docs/ARCHITECTURE.md §7.6).
 *
 * Periods are created on demand: resolveOpenPeriod() finds the month covering
 * a date and creates it (open) when it does not exist yet, so posting never
 * requires periods to be prepared in advance. The fiscal-year label follows
 * the `financial_year_start_month` setting (default 7: Jul 2026 – Jun 2027 is
 * "2026-2027"; a January start yields "2026").
 *
 * Locking: postings read their period with a shared lock and close/reopen take
 * an exclusive lock, so (on MySQL) a period cannot be closed while a posting
 * into it is still in flight.
 */
class AccountingPeriodService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return LengthAwarePaginator<int, AccountingPeriod> */
    public function paginate(int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(
            AccountingPeriod::query()
                ->with('closedBy:id,name')
                ->withCount([
                    'journalEntries as draft_entries_count' => fn (Builder $query) => $query->where('status', JournalStatus::Draft->value),
                    'journalEntries as ledger_entries_count' => fn (Builder $query) => $query->inLedger(),
                ]),
        )
            ->allowedFilters(
                AllowedFilter::exact('fiscal_year'),
                AllowedFilter::exact('status'),
            )
            ->allowedSorts('start_date', 'name', 'fiscal_year', 'status')
            ->defaultSort('-start_date')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * The open period covering the date, created (open) when missing.
     *
     * @throws BusinessRuleException 422 when the covering period is closed
     */
    public function resolveOpenPeriod(CarbonInterface|string $date): AccountingPeriod
    {
        $period = $this->resolvePeriod($date);

        // Re-read with a shared lock: a concurrent close() (exclusive lock) waits
        // for this transaction, and this posting waits for a close in progress.
        $period = AccountingPeriod::query()->whereKey($period->getKey())->sharedLock()->firstOrFail();

        if (! $period->isOpen()) {
            throw new BusinessRuleException(
                "Accounting period {$period->name} is closed.",
                422,
                ['entry_date' => ["Accounting period {$period->name} is closed."]],
                'period_closed',
            );
        }

        return $period;
    }

    /** The period covering the date (any status), created (open) when missing. */
    public function resolvePeriod(CarbonInterface|string $date): AccountingPeriod
    {
        $day = $this->day($date);

        $existing = AccountingPeriod::query()->covering($day)->orderBy('start_date')->first();
        if ($existing !== null) {
            return $existing;
        }

        try {
            // Savepoint, so a duplicate-key failure does not poison the caller's transaction.
            return DB::transaction(fn (): AccountingPeriod => AccountingPeriod::query()->create($this->attributesForMonth($day)));
        } catch (UniqueConstraintViolationException) {
            // A concurrent transaction created the month first: read it with a locking read
            // (a plain consistent read may not see the newly committed row).
            return AccountingPeriod::query()->covering($day)->sharedLock()->firstOrFail();
        }
    }

    /**
     * Closes a period. Fails (409) when it is already closed or still holds draft vouchers.
     */
    public function close(AccountingPeriod $period, ?User $actor = null): AccountingPeriod
    {
        return DB::transaction(function () use ($period, $actor): AccountingPeriod {
            $locked = AccountingPeriod::query()->whereKey($period->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw new BusinessRuleException("Accounting period {$locked->name} is already closed.", 409, [], 'period_already_closed');
            }

            $drafts = JournalEntry::query()
                ->where('status', JournalStatus::Draft->value)
                ->where(fn (Builder $query) => $query
                    ->where('accounting_period_id', $locked->getKey())
                    ->orWhereBetween('entry_date', [$locked->start_date->toDateString(), $locked->end_date->toDateString()]))
                ->count();

            if ($drafts > 0) {
                throw new BusinessRuleException(
                    "Accounting period {$locked->name} has {$drafts} draft ".($drafts === 1 ? 'voucher' : 'vouchers').'. Post or delete them before closing the period.',
                    409,
                    [],
                    'period_has_drafts',
                );
            }

            $locked->forceFill([
                'status' => PeriodStatus::Closed,
                'closed_by' => $actor?->getKey() ?? auth()->id(),
                'closed_at' => now(),
            ])->save();

            $this->audit->log('accounting_period.closed', $locked, ['status' => PeriodStatus::Open->value], ['status' => PeriodStatus::Closed->value], [
                'name' => $locked->name,
                'fiscal_year' => $locked->fiscal_year,
            ]);

            return $locked->load('closedBy:id,name');
        }, 3);
    }

    /** Reopens a closed period (409 when it is already open). */
    public function reopen(AccountingPeriod $period): AccountingPeriod
    {
        return DB::transaction(function () use ($period): AccountingPeriod {
            $locked = AccountingPeriod::query()->whereKey($period->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isOpen()) {
                throw new BusinessRuleException("Accounting period {$locked->name} is already open.", 409, [], 'period_already_open');
            }

            $previous = [
                'status' => PeriodStatus::Closed->value,
                'closed_by' => $locked->closed_by,
                'closed_at' => $locked->closed_at?->toIso8601String(),
            ];

            $locked->forceFill(['status' => PeriodStatus::Open, 'closed_by' => null, 'closed_at' => null])->save();

            $this->audit->log('accounting_period.reopened', $locked, $previous, ['status' => PeriodStatus::Open->value], [
                'name' => $locked->name,
                'fiscal_year' => $locked->fiscal_year,
            ]);

            return $locked->load('closedBy:id,name');
        }, 3);
    }

    /**
     * Creates the twelve monthly periods of the fiscal year starting in
     * $startYear (from the configured start month). Existing periods are kept
     * untouched, so the call is idempotent.
     *
     * @return Collection<int, AccountingPeriod> the twelve periods, oldest first
     */
    public function generateFiscalYear(int $startYear): Collection
    {
        $start = CarbonImmutable::create($startYear, $this->startMonth(), 1)->startOfDay();

        return DB::transaction(function () use ($start): Collection {
            $periods = collect();
            $created = [];

            for ($month = 0; $month < 12; $month++) {
                $day = $start->addMonthsNoOverflow($month);
                $existing = AccountingPeriod::query()->covering($day)->first();
                $period = $existing ?? $this->resolvePeriod($day);

                if ($existing === null) {
                    $created[] = $period->name;
                }

                $periods->push($period);
            }

            $this->audit->log('accounting_period.generated', null, [], [], [
                'fiscal_year' => $this->fiscalYearLabel($start),
                'created' => $created,
            ]);

            return $periods->map(fn (AccountingPeriod $period) => $period->fresh(['closedBy:id,name']));
        }, 3);
    }

    /** Fiscal-year label for a date, e.g. "2026-2027" (July start) or "2026" (January start). */
    public function fiscalYearLabel(CarbonInterface|string $date): string
    {
        $startYear = $this->fiscalYearStart($date)->year;

        return $this->startMonth() === 1 ? (string) $startYear : $startYear.'-'.($startYear + 1);
    }

    /** First day of the fiscal year containing the date. */
    public function fiscalYearStart(CarbonInterface|string $date): CarbonImmutable
    {
        $day = $this->day($date);
        $startMonth = $this->startMonth();
        $year = $day->month >= $startMonth ? $day->year : $day->year - 1;

        return CarbonImmutable::create($year, $startMonth, 1)->startOfDay();
    }

    /** Configured first month of the fiscal year (1–12, default July). */
    public function startMonth(): int
    {
        $month = (int) setting('financial_year_start_month', 7);

        return $month >= 1 && $month <= 12 ? $month : 7;
    }

    /** @return array<string, mixed> */
    private function attributesForMonth(CarbonImmutable $day): array
    {
        $start = $day->startOfMonth();

        return [
            'name' => $start->format('M Y'),
            'fiscal_year' => $this->fiscalYearLabel($start),
            'start_date' => $start->toDateString(),
            'end_date' => $start->endOfMonth()->toDateString(),
            'status' => PeriodStatus::Open,
        ];
    }

    private function day(CarbonInterface|string $date): CarbonImmutable
    {
        return ($date instanceof CarbonInterface ? CarbonImmutable::instance($date) : CarbonImmutable::parse($date))->startOfDay();
    }
}
