<?php

namespace Tests\Unit\Accounting;

use App\Enums\JournalStatus;
use App\Enums\VoucherType;
use App\Models\AuditLog;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\PostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class JournalServiceTest extends TestCase
{
    use BuildsLedgerFixtures, RefreshDatabase;

    private JournalService $journals;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 10:00:00');
        $this->seedChartOfAccounts();
        $this->journals = app(JournalService::class);
        $this->user = User::factory()->create();
    }

    public function test_create_draft_numbers_the_voucher_and_assigns_the_period(): void
    {
        $entry = $this->journals->createDraft($this->voucherData([['1110', '1500.50', '0'], ['3100', '0', '1500.50']]), $this->user);

        $this->assertSame(JournalStatus::Draft, $entry->status);
        $this->assertSame('JV-2026-00001', $entry->voucher_no);
        $this->assertFalse($entry->is_system);
        $this->assertSame('2026-12-10', $entry->entry_date->toDateString());
        $this->assertSame('Dec 2026', $entry->period->name);
        $this->assertSame('1500.50', $entry->total_debit);
        $this->assertSame('1500.50', $entry->total_credit);
        $this->assertSame($this->user->getKey(), $entry->created_by);
        $this->assertNull($entry->posted_at);
        $this->assertSame([1, 2], $entry->lines->pluck('line_no')->all());
        $this->assertSame('1110', $entry->lines->first()->account->code);
    }

    /**
     * @return array<string, array{0: list<array{0: string, 1: string, 2: string}>, 1: string, 2: VoucherType}>
     */
    public static function invalidVouchers(): array
    {
        return [
            'single line' => [[['1110', '100', '0']], 'lines', VoucherType::Journal],
            'both sides on a line' => [[['1110', '100', '100'], ['3100', '0', '0']], 'lines.0.debit', VoucherType::Journal],
            'zero line' => [[['1110', '100', '0'], ['3100', '0', '100'], ['4200', '0', '0']], 'lines.2.debit', VoucherType::Journal],
            'negative amount' => [[['1110', '-100', '0'], ['3100', '0', '-100']], 'lines.0.debit', VoucherType::Journal],
            'unbalanced' => [[['1110', '100', '0'], ['3100', '0', '90']], 'lines', VoucherType::Journal],
            'group account' => [[['1100', '100', '0'], ['3100', '0', '100']], 'lines.0.account_id', VoucherType::Journal],
            'payment without a cash credit' => [[['5100', '100', '0'], ['2110', '0', '100']], 'lines', VoucherType::Payment],
            'receipt without a cash debit' => [[['2110', '100', '0'], ['4200', '0', '100']], 'lines', VoucherType::Receipt],
            'contra with a non-cash account' => [[['1131', '100', '0'], ['4200', '0', '100']], 'lines.1.account_id', VoucherType::Contra],
        ];
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $lines */
    #[DataProvider('invalidVouchers')]
    public function test_invalid_vouchers_are_rejected(array $lines, string $errorKey, VoucherType $type): void
    {
        $exception = $this->assertBusinessRule(fn () => $this->journals->createDraft($this->voucherData($lines, '2026-12-10', $type)), 422, 'journal_invalid');

        $this->assertArrayHasKey($errorKey, $exception->errors());
        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_inactive_and_unknown_accounts_are_rejected(): void
    {
        $this->account('4200')->update(['is_active' => false]);
        $exception = $this->assertBusinessRule(
            fn () => $this->journals->createDraft($this->voucherData([['1110', '100', '0'], ['4200', '0', '100']])),
            422,
            'journal_invalid',
        );
        $this->assertStringContainsString('inactive', $exception->errors()['lines.1.account_id'][0]);

        $data = $this->voucherData([['1110', '100', '0'], ['3100', '0', '100']]);
        $data['lines'][1]['account_id'] = 999999;
        $exception = $this->assertBusinessRule(fn () => $this->journals->createDraft($data), 422, 'journal_invalid');
        $this->assertArrayHasKey('lines.1.account_id', $exception->errors());
    }

    public function test_valid_typed_vouchers_are_accepted(): void
    {
        $payment = $this->journals->createDraft($this->voucherData([['5100', '100', '0'], ['1110', '0', '100']], '2026-12-10', VoucherType::Payment));
        $receipt = $this->journals->createDraft($this->voucherData([['1121', '100', '0'], ['4200', '0', '100']], '2026-12-10', VoucherType::Receipt));
        $contra = $this->journals->createDraft($this->voucherData([['1131', '100', '0'], ['1110', '0', '100']], '2026-12-10', VoucherType::Contra));

        $this->assertSame('PV-2026-00001', $payment->voucher_no);
        $this->assertSame('RV-2026-00001', $receipt->voucher_no);
        $this->assertSame('CV-2026-00001', $contra->voucher_no);
    }

    public function test_post_validates_again_and_records_who_posted(): void
    {
        $draft = $this->journals->createDraft($this->voucherData([['1110', '700', '0'], ['4200', '0', '700']]), $this->user);

        $posted = $this->journals->post($draft, $this->user);

        $this->assertSame(JournalStatus::Posted, $posted->status);
        $this->assertSame($this->user->getKey(), $posted->posted_by);
        $this->assertNotNull($posted->posted_at);
        $this->assertTrue(AuditLog::query()->where('event', 'journal.posted')->where('auditable_id', $posted->getKey())->exists());

        $this->assertBusinessRule(fn () => $this->journals->post($posted), 409, 'journal_not_draft');

        // An account deactivated after the draft was saved blocks posting.
        $other = $this->journals->createDraft($this->voucherData([['1110', '50', '0'], ['4300', '0', '50']]));
        $this->account('4300')->update(['is_active' => false]);
        $this->assertBusinessRule(fn () => $this->journals->post($other), 422, 'journal_invalid');
        $this->assertSame(JournalStatus::Draft, $other->fresh()->status);
    }

    public function test_update_draft_rewrites_lines_and_renumbers_when_the_type_changes(): void
    {
        $draft = $this->journals->createDraft($this->voucherData([['1110', '100', '0'], ['3100', '0', '100']]));

        $same = $this->journals->updateDraft($draft, $this->voucherData([['1110', '250', '0'], ['4200', '0', '200'], ['4300', '0', '50']], '2026-12-12'), $this->user);
        $this->assertSame('JV-2026-00001', $same->voucher_no);
        $this->assertSame('250.00', $same->total_debit);
        $this->assertCount(3, $same->lines);
        $this->assertSame(3, JournalLine::query()->where('journal_entry_id', $draft->getKey())->count());
        $this->assertSame($this->user->getKey(), $same->updated_by);

        $renumbered = $this->journals->updateDraft($draft, $this->voucherData([['5100', '80', '0'], ['1110', '0', '80']], '2026-12-12', VoucherType::Payment));
        $this->assertSame(VoucherType::Payment, $renumbered->voucher_type);
        $this->assertSame('PV-2026-00001', $renumbered->voucher_no);
    }

    public function test_posted_and_system_entries_cannot_be_edited_or_deleted(): void
    {
        $posted = $this->postManual([['1110', '100', '0'], ['3100', '0', '100']]);
        $data = $this->voucherData([['1110', '1', '0'], ['3100', '0', '1']]);

        $this->assertBusinessRule(fn () => $this->journals->updateDraft($posted, $data), 409, 'journal_not_draft');
        $this->assertBusinessRule(fn () => $this->journals->deleteDraft($posted), 409, 'journal_not_draft');

        $system = app(PostingService::class)->postInvoice($this->makeInvoice('1000.00'));
        $this->assertBusinessRule(fn () => $this->journals->updateDraft($system, $data), 409, 'journal_system_entry');
        $this->assertBusinessRule(fn () => $this->journals->deleteDraft($system), 409, 'journal_system_entry');
        $this->assertBusinessRule(fn () => $this->journals->reverse($system, 'Wrong student'), 409, 'journal_system_entry');
    }

    public function test_delete_draft_removes_the_entry_and_its_lines(): void
    {
        $draft = $this->journals->createDraft($this->voucherData([['1110', '100', '0'], ['3100', '0', '100']]));

        $this->journals->deleteDraft($draft);

        $this->assertNull(JournalEntry::query()->find($draft->getKey()));
        $this->assertSame(0, JournalLine::query()->count());
    }

    public function test_reverse_creates_a_swapped_posted_entry_and_marks_the_original(): void
    {
        $original = $this->postManual([['1110', '1200', '0'], ['4200', '0', '1200']], '2026-12-10');

        $reversal = $this->journals->reverse($original, 'Posted to the wrong income account', '2026-12-14', $this->user);

        $this->assertSame(JournalStatus::Posted, $reversal->status);
        $this->assertSame('JV-2026-00002', $reversal->voucher_no);
        $this->assertSame('2026-12-14', $reversal->entry_date->toDateString());
        $this->assertSame($original->getKey(), $reversal->reversal_of_id);
        $this->assertSame($original->voucher_no, $reversal->reference);
        $this->assertSame("Reversal of {$original->voucher_no}: Posted to the wrong income account", $reversal->narration);
        $this->assertSame(['0.00', '1200.00'], [$reversal->lines[0]->debit, $reversal->lines[0]->credit]);
        $this->assertSame(['1200.00', '0.00'], [$reversal->lines[1]->debit, $reversal->lines[1]->credit]);

        $original->refresh();
        $this->assertSame(JournalStatus::Reversed, $original->status);
        $this->assertSame($reversal->getKey(), $original->reversed_by_entry_id);
        $this->assertSame('Posted to the wrong income account', $original->reversal_reason);
        $this->assertTrue(AuditLog::query()->where('event', 'journal.reversed')->where('auditable_id', $original->getKey())->exists());

        $this->assertBusinessRule(fn () => $this->journals->reverse($original, 'Again'), 409, 'journal_already_reversed');
        $this->assertBusinessRule(fn () => $this->journals->reverse($reversal, 'Undo the undo'), 409, 'journal_is_reversal');
    }

    public function test_reverse_guards_drafts_dates_and_reasons(): void
    {
        $draft = $this->journals->createDraft($this->voucherData([['1110', '100', '0'], ['3100', '0', '100']]));
        $this->assertBusinessRule(fn () => $this->journals->reverse($draft, 'Not posted'), 409, 'journal_not_posted');

        $posted = $this->postManual([['1110', '100', '0'], ['3100', '0', '100']], '2026-12-10');
        $exception = $this->assertBusinessRule(fn () => $this->journals->reverse($posted, 'Too early', '2026-12-09'), 422);
        $this->assertArrayHasKey('date', $exception->errors());

        $exception = $this->assertBusinessRule(fn () => $this->journals->reverse($posted, '   '), 422);
        $this->assertArrayHasKey('reason', $exception->errors());

        $this->assertSame(JournalStatus::Posted, $posted->fresh()->status);
    }

    public function test_create_and_post_posts_in_one_step(): void
    {
        $entry = $this->journals->createAndPost($this->voucherData([['1110', '300', '0'], ['3100', '0', '300']]), $this->user);

        $this->assertSame(JournalStatus::Posted, $entry->status);
        $this->assertSame($this->user->getKey(), $entry->posted_by);
        $this->assertSame($this->user->getKey(), $entry->created_by);
    }

    public function test_paginate_filters_by_account_status_and_search(): void
    {
        $this->postManual([['1110', '100', '0'], ['3100', '0', '100']], '2026-12-10', VoucherType::Journal, 'Opening capital');
        $this->journals->createDraft($this->voucherData([['1131', '50', '0'], ['4200', '0', '50']], '2026-12-11', VoucherType::Journal, 'Bank interest'));

        request()->merge(['filter' => ['status' => 'draft']]);
        $this->assertSame(['Bank interest'], collect($this->journals->paginate(null, 15)->items())->pluck('narration')->all());

        request()->replace(['filter' => ['account_id' => (string) $this->account('3100')->getKey()]]);
        $this->assertSame(['Opening capital'], collect($this->journals->paginate(null, 15)->items())->pluck('narration')->all());

        request()->replace([]);
        $this->assertSame(['Bank interest'], collect($this->journals->paginate('interest', 15)->items())->pluck('narration')->all());
    }
}
