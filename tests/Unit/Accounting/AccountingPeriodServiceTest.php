<?php

namespace Tests\Unit\Accounting;

use App\Enums\PeriodStatus;
use App\Enums\VoucherType;
use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Accounting\AccountingPeriodService;
use App\Services\Accounting\JournalService;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class AccountingPeriodServiceTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    private AccountingPeriodService $periods;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seedChartOfAccounts();
        $this->periods = app(AccountingPeriodService::class);
    }

    public function test_resolve_open_period_creates_the_month_with_the_fiscal_year_label(): void
    {
        $period = $this->periods->resolveOpenPeriod('2026-12-20');

        $this->assertSame('Dec 2026', $period->name);
        $this->assertSame('2026-2027', $period->fiscal_year);
        $this->assertSame('2026-12-01', $period->start_date->toDateString());
        $this->assertSame('2026-12-31', $period->end_date->toDateString());
        $this->assertSame(PeriodStatus::Open, $period->status);

        // Idempotent: the same month is reused.
        $this->assertSame($period->getKey(), $this->periods->resolveOpenPeriod('2026-12-01')->getKey());
        $this->assertSame(1, AccountingPeriod::query()->count());

        // Months before the July start belong to the previous fiscal year.
        $this->assertSame('2025-2026', $this->periods->resolveOpenPeriod('2026-06-30')->fiscal_year);
    }

    public function test_fiscal_year_labels_follow_the_start_month_setting(): void
    {
        $this->assertSame(7, $this->periods->startMonth());
        $this->assertSame('2026-07-01', $this->periods->fiscalYearStart('2027-03-10')->toDateString());

        app(SettingsService::class)->set('financial_year_start_month', 1);

        $this->assertSame('2026', $this->periods->fiscalYearLabel('2026-12-31'));
        $this->assertSame('2026-01-01', $this->periods->fiscalYearStart('2026-12-31')->toDateString());
        $this->assertSame('2027', $this->periods->resolveOpenPeriod('2027-01-15')->fiscal_year);
    }

    public function test_resolve_open_period_rejects_a_closed_period(): void
    {
        $period = $this->periods->resolveOpenPeriod('2026-11-10');
        $this->periods->close($period);

        $exception = $this->assertBusinessRule(fn () => $this->periods->resolveOpenPeriod('2026-11-30'), 422, 'period_closed');
        $this->assertArrayHasKey('entry_date', $exception->errors());

        // resolvePeriod still returns it (any status).
        $this->assertSame($period->getKey(), $this->periods->resolvePeriod('2026-11-30')->getKey());
    }

    public function test_close_and_reopen_are_guarded_and_audited(): void
    {
        $user = User::factory()->create();
        $period = $this->periods->resolveOpenPeriod('2026-11-10');

        $closed = $this->periods->close($period, $user);
        $this->assertSame(PeriodStatus::Closed, $closed->status);
        $this->assertSame($user->getKey(), $closed->closed_by);
        $this->assertNotNull($closed->closed_at);
        $this->assertTrue(AuditLog::query()->where('event', 'accounting_period.closed')->where('auditable_id', $period->getKey())->exists());

        $this->assertBusinessRule(fn () => $this->periods->close($period), 409, 'period_already_closed');

        $reopened = $this->periods->reopen($period);
        $this->assertSame(PeriodStatus::Open, $reopened->status);
        $this->assertNull($reopened->closed_by);
        $this->assertNull($reopened->closed_at);
        $this->assertTrue(AuditLog::query()->where('event', 'accounting_period.reopened')->exists());

        $this->assertBusinessRule(fn () => $this->periods->reopen($period), 409, 'period_already_open');
    }

    public function test_a_period_with_draft_vouchers_cannot_be_closed(): void
    {
        $journals = app(JournalService::class);
        $draft = $journals->createDraft($this->voucherData([['1110', '500', '0'], ['3100', '0', '500']], '2026-11-20'));
        $period = $draft->period;

        $this->assertBusinessRule(fn () => $this->periods->close($period), 409, 'period_has_drafts');

        $journals->post($draft);
        $this->assertSame(PeriodStatus::Closed, $this->periods->close($period)->status);

        // Posting into the closed period is now impossible.
        $this->assertBusinessRule(
            fn () => $journals->createAndPost($this->voucherData([['1110', '100', '0'], ['3100', '0', '100']], '2026-11-25', VoucherType::Journal)),
            422,
            'period_closed',
        );
    }

    public function test_generate_fiscal_year_creates_twelve_months_idempotently(): void
    {
        $existing = $this->periods->resolveOpenPeriod('2026-09-15');

        $periods = $this->periods->generateFiscalYear(2026);

        $this->assertCount(12, $periods);
        $this->assertSame('Jul 2026', $periods->first()->name);
        $this->assertSame('Jun 2027', $periods->last()->name);
        $this->assertSame(['2026-2027'], $periods->pluck('fiscal_year')->unique()->values()->all());
        $this->assertSame($existing->getKey(), $periods->firstWhere('name', 'Sep 2026')->getKey());
        $this->assertSame(12, AccountingPeriod::query()->count());

        $log = AuditLog::query()->where('event', 'accounting_period.generated')->latest('id')->firstOrFail();
        $this->assertCount(11, $log->meta['created']);

        $this->assertCount(12, $this->periods->generateFiscalYear(2026));
        $this->assertSame(12, AccountingPeriod::query()->count());
        $this->assertSame([], AuditLog::query()->where('event', 'accounting_period.generated')->latest('id')->firstOrFail()->meta['created'] ?? []);
    }
}
