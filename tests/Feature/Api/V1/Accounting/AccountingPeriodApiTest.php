<?php

namespace Tests\Feature\Api\V1\Accounting;

use App\Enums\PeriodStatus;
use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Services\Accounting\AccountingPeriodService;
use App\Services\Accounting\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class AccountingPeriodApiTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seedChartOfAccounts();
    }

    public function test_guests_and_unauthorized_users_are_rejected(): void
    {
        $period = app(AccountingPeriodService::class)->resolveOpenPeriod('2026-12-01');

        $this->assertApiError($this->getJson('/api/v1/accounting-periods'), 401);
        $this->assertApiError($this->postJson("/api/v1/accounting-periods/{$period->id}/close"), 401);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/accounting-periods'), 403);

        // Managers may view periods but not manage them.
        $this->actingAsRole('Manager');
        $this->assertApiSuccess($this->getJson('/api/v1/accounting-periods'));
        $this->assertApiError($this->postJson('/api/v1/accounting-periods/generate', ['start_year' => 2026]), 403);
        $this->assertApiError($this->postJson("/api/v1/accounting-periods/{$period->id}/close"), 403);
        $this->assertApiError($this->postJson("/api/v1/accounting-periods/{$period->id}/reopen"), 403);
    }

    public function test_generate_lists_and_filters_a_fiscal_year(): void
    {
        $this->actingAsRole('Accountant');

        $this->assertApiError($this->postJson('/api/v1/accounting-periods/generate', ['start_year' => 1990]), 422)
            ->assertJsonValidationErrors('start_year');

        $generated = $this->assertApiSuccess($this->postJson('/api/v1/accounting-periods/generate', ['start_year' => 2026]));
        $generated->assertJsonCount(12, 'data')
            ->assertJsonPath('message', 'Accounting periods generated for fiscal year 2026-2027.')
            ->assertJsonPath('data.0.name', 'Jul 2026')
            ->assertJsonPath('data.11.name', 'Jun 2027')
            ->assertJsonPath('data.0.can.close', true);
        $this->assertTrue(AuditLog::query()->where('event', 'accounting_period.generated')->exists());

        // Idempotent.
        $this->assertApiSuccess($this->postJson('/api/v1/accounting-periods/generate', ['start_year' => 2026]))->assertJsonCount(12, 'data');
        $this->assertSame(12, AccountingPeriod::query()->count());

        $list = $this->assertApiSuccess($this->getJson('/api/v1/accounting-periods?filter[fiscal_year]=2026-2027&per_page=5'));
        $list->assertJsonPath('meta.total', 12)
            ->assertJsonPath('data.0.name', 'Jun 2027')
            ->assertJsonPath('data.0.draft_entries_count', 0);

        $this->assertApiError($this->getJson('/api/v1/accounting-periods?filter[status]=archived'), 422);
    }

    public function test_close_and_reopen_a_period(): void
    {
        $user = $this->actingAsRole('Accountant');
        $period = app(AccountingPeriodService::class)->resolveOpenPeriod('2026-11-01');

        $closed = $this->assertApiSuccess($this->postJson("/api/v1/accounting-periods/{$period->id}/close"));
        $closed->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.closed_by.id', $user->id)
            ->assertJsonPath('data.can.close', false)
            ->assertJsonPath('data.can.reopen', true);

        $this->assertApiError($this->postJson("/api/v1/accounting-periods/{$period->id}/close"), 409)
            ->assertJsonPath('code', 'period_already_closed');

        // A closed period rejects new vouchers.
        $this->assertApiError($this->postJson('/api/v1/journal-entries', $this->voucherData([['1110', '10', '0'], ['3100', '0', '10']], '2026-11-15')), 422)
            ->assertJsonPath('code', 'period_closed');

        $this->assertApiSuccess($this->postJson("/api/v1/accounting-periods/{$period->id}/reopen"))
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.closed_by', null);
        $this->assertSame(PeriodStatus::Open, $period->fresh()->status);

        $this->assertApiError($this->postJson("/api/v1/accounting-periods/{$period->id}/reopen"), 409)
            ->assertJsonPath('code', 'period_already_open');
        $this->assertApiError($this->postJson('/api/v1/accounting-periods/999999/close'), 404);
    }

    public function test_a_period_with_drafts_cannot_be_closed(): void
    {
        $this->actingAsRole('Accountant');
        $draft = app(JournalService::class)->createDraft($this->voucherData([['1110', '10', '0'], ['3100', '0', '10']], '2026-12-05'));

        $this->assertApiError($this->postJson("/api/v1/accounting-periods/{$draft->accounting_period_id}/close"), 409)
            ->assertJsonPath('code', 'period_has_drafts');
    }
}
