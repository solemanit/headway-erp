<?php

namespace Tests\Feature\Api\V1\Accounting;

use App\Enums\JournalStatus;
use App\Enums\VoucherType;
use App\Models\JournalEntry;
use App\Models\Student;
use App\Services\Accounting\JournalService;
use App\Services\Accounting\PostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Unit\Accounting\Concerns\BuildsLedgerFixtures;

class JournalEntryApiTest extends TestCase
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
        $this->assertApiError($this->getJson('/api/v1/journal-entries'), 401);
        $this->assertApiError($this->postJson('/api/v1/journal-entries', []), 401);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/journal-entries'), 403);
        $this->assertApiError($this->postJson('/api/v1/journal-entries', $this->voucherData([['1110', '10', '0'], ['3100', '0', '10']])), 403);
    }

    public function test_accountant_saves_a_draft_voucher(): void
    {
        $user = $this->actingAsRole('Accountant');
        $student = Student::factory()->create();
        $payload = $this->voucherData([['1150', '1500.75', '0'], ['4200', '0', '1500.75']], '2026-12-10', VoucherType::Journal, 'Certificate re-issue fee billed');
        $payload['lines'][0]['student_id'] = $student->id;
        $payload['lines'][0]['description'] = 'Re-issue fee';

        $response = $this->assertApiSuccess($this->postJson('/api/v1/journal-entries', $payload), 201);

        $response->assertJsonPath('data.voucher_no', 'JV-2026-00001')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.total_debit', '1500.75')
            ->assertJsonPath('data.amount_in_words', 'Taka One Thousand Five Hundred and Seventy Five Paisa Only')
            ->assertJsonPath('data.period.name', 'Dec 2026')
            ->assertJsonPath('data.created_by.id', $user->id)
            ->assertJsonPath('data.lines.0.account.code', '1150')
            ->assertJsonPath('data.lines.0.student.id', $student->id)
            ->assertJsonPath('data.lines.0.description', 'Re-issue fee')
            ->assertJsonPath('data.can.edit', true)
            ->assertJsonPath('data.can.delete', false)
            ->assertJsonPath('data.can.post', true)
            ->assertJsonPath('data.can.reverse', false);
    }

    public function test_store_validates_the_payload_and_double_entry_rules(): void
    {
        $this->actingAsRole('Accountant');

        $this->assertApiError($this->postJson('/api/v1/journal-entries', ['voucher_type' => 'memo', 'entry_date' => '10/12/2026', 'lines' => [['account_id' => 1]]]), 422)
            ->assertJsonValidationErrors(['voucher_type', 'entry_date', 'lines']);

        $payload = $this->voucherData([['1110', '10.555', '0'], ['3100', '0', '10.555']]);
        $this->assertApiError($this->postJson('/api/v1/journal-entries', $payload), 422)
            ->assertJsonValidationErrors(['lines.0.debit']);

        $this->assertApiError($this->postJson('/api/v1/journal-entries', $this->voucherData([['1110', '100', '0'], ['3100', '0', '90']])), 422)
            ->assertJsonPath('code', 'journal_invalid')
            ->assertJsonValidationErrors(['lines']);

        $this->assertApiError($this->postJson('/api/v1/journal-entries', $this->voucherData([['1100', '100', '0'], ['3100', '0', '100']])), 422)
            ->assertJsonValidationErrors(['lines.0.account_id']);

        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_store_with_post_requires_the_approve_permission(): void
    {
        $payload = [...$this->voucherData([['5100', '2000', '0'], ['1110', '0', '2000']], '2026-12-10', VoucherType::Payment), 'post' => true];

        $this->actingAsUserWithPermissions(['journal_entries.create']);
        $this->assertApiError($this->postJson('/api/v1/journal-entries', $payload), 403);

        $user = $this->actingAsRole('Accountant');
        $this->assertApiSuccess($this->postJson('/api/v1/journal-entries', $payload), 201)
            ->assertJsonPath('data.voucher_no', 'PV-2026-00001')
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.posted_by.id', $user->id)
            ->assertJsonPath('data.can.reverse', true);
    }

    public function test_index_show_and_filters(): void
    {
        $this->actingAsRole('Manager');
        $posted = $this->postManual([['1110', '100', '0'], ['3100', '0', '100']], '2026-12-10', VoucherType::Journal, 'Opening capital');
        app(JournalService::class)->createDraft($this->voucherData([['1131', '50', '0'], ['4200', '0', '50']], '2026-12-11', VoucherType::Journal, 'Bank interest'));

        $all = $this->assertApiSuccess($this->getJson('/api/v1/journal-entries'));
        $all->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.narration', 'Bank interest');

        $this->assertApiSuccess($this->getJson('/api/v1/journal-entries?filter[status]=posted'))
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $posted->id);
        $this->assertApiSuccess($this->getJson('/api/v1/journal-entries?filter[account_id]='.$this->account('1131')->id))
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.narration', 'Bank interest');
        $this->assertApiSuccess($this->getJson('/api/v1/journal-entries?filter[date_from]=2026-12-11&filter[date_to]=2026-12-31'))
            ->assertJsonPath('meta.total', 1);
        $this->assertApiSuccess($this->getJson('/api/v1/journal-entries?search=capital'))
            ->assertJsonPath('meta.total', 1);
        $this->assertApiError($this->getJson('/api/v1/journal-entries?filter[date_from]=2026-12-11&filter[date_to]=2026-12-01'), 422);
        $this->assertApiError($this->getJson('/api/v1/journal-entries?sort=narration'), 400);

        $this->assertApiSuccess($this->getJson("/api/v1/journal-entries/{$posted->id}"))
            ->assertJsonPath('data.voucher_no', $posted->voucher_no)
            ->assertJsonCount(2, 'data.lines')
            ->assertJsonPath('data.can.post', false)
            ->assertJsonPath('data.can.edit', false);
        $this->assertApiError($this->getJson('/api/v1/journal-entries/999999'), 404);
    }

    public function test_drafts_are_updated_and_deleted_but_posted_vouchers_are_not(): void
    {
        $this->actingAsRole('Accountant');
        $draft = app(JournalService::class)->createDraft($this->voucherData([['1110', '100', '0'], ['3100', '0', '100']]));

        $this->assertApiSuccess($this->putJson("/api/v1/journal-entries/{$draft->id}", $this->voucherData([['1110', '300', '0'], ['3100', '0', '300']], '2026-12-12')))
            ->assertJsonPath('data.total_debit', '300.00')
            ->assertJsonPath('data.entry_date', '2026-12-12');

        $this->assertApiError($this->deleteJson("/api/v1/journal-entries/{$draft->id}"), 403);

        $this->actingAsRole('Administrator');
        $this->assertApiSuccess($this->deleteJson("/api/v1/journal-entries/{$draft->id}"));
        $this->assertNull(JournalEntry::query()->find($draft->id));

        $posted = $this->postManual([['1110', '100', '0'], ['3100', '0', '100']]);
        $this->assertApiError($this->putJson("/api/v1/journal-entries/{$posted->id}", $this->voucherData([['1110', '1', '0'], ['3100', '0', '1']])), 409)
            ->assertJsonPath('code', 'journal_not_draft');
        $this->assertApiError($this->deleteJson("/api/v1/journal-entries/{$posted->id}"), 409)
            ->assertJsonPath('code', 'journal_not_draft');
    }

    public function test_posting_a_draft(): void
    {
        $draft = app(JournalService::class)->createDraft($this->voucherData([['1110', '100', '0'], ['3100', '0', '100']]));

        $this->actingAsRole('Manager');
        $this->assertApiError($this->postJson("/api/v1/journal-entries/{$draft->id}/post"), 403);

        $user = $this->actingAsRole('Accountant');
        $this->assertApiSuccess($this->postJson("/api/v1/journal-entries/{$draft->id}/post"))
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.posted_by.id', $user->id);

        $this->assertApiError($this->postJson("/api/v1/journal-entries/{$draft->id}/post"), 409)
            ->assertJsonPath('code', 'journal_not_draft');
    }

    public function test_reversing_a_posted_voucher(): void
    {
        $posted = $this->postManual([['1110', '800', '0'], ['4200', '0', '800']], '2026-12-10');
        $this->actingAsRole('Accountant');

        $this->assertApiError($this->postJson("/api/v1/journal-entries/{$posted->id}/reverse", []), 422)
            ->assertJsonValidationErrors('reason');
        $this->assertApiError($this->postJson("/api/v1/journal-entries/{$posted->id}/reverse", ['reason' => 'Too early', 'date' => '2026-12-01']), 422)
            ->assertJsonValidationErrors('date');

        $response = $this->assertApiSuccess($this->postJson("/api/v1/journal-entries/{$posted->id}/reverse", ['reason' => 'Wrong income account']), 201);
        $response->assertJsonPath('data.reversal_of.id', $posted->id)
            ->assertJsonPath('data.entry_date', '2026-12-15')
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.lines.0.credit', '800.00')
            ->assertJsonPath('data.can.reverse', false);
        $this->assertSame(JournalStatus::Reversed, $posted->fresh()->status);

        $this->assertApiError($this->postJson("/api/v1/journal-entries/{$posted->id}/reverse", ['reason' => 'Again']), 409)
            ->assertJsonPath('code', 'journal_already_reversed');

        $system = app(PostingService::class)->postInvoice($this->makeInvoice('1000.00'));
        $this->assertApiError($this->postJson("/api/v1/journal-entries/{$system->id}/reverse", ['reason' => 'Not allowed']), 409)
            ->assertJsonPath('code', 'journal_system_entry');
        $this->assertApiError($this->putJson("/api/v1/journal-entries/{$system->id}", $this->voucherData([['1110', '1', '0'], ['3100', '0', '1']])), 409)
            ->assertJsonPath('code', 'journal_system_entry');
    }

    public function test_voucher_pdf_is_rendered_inline_or_downloaded(): void
    {
        $posted = $this->postManual([['1110', '12345678.90', '0'], ['3100', '0', '12345678.90']]);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson("/api/v1/journal-entries/{$posted->id}/pdf"), 403);

        $this->actingAsRole('Manager');
        $inline = $this->get("/api/v1/journal-entries/{$posted->id}/pdf");
        $inline->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame("inline; filename={$posted->voucher_no}.pdf", $inline->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $inline->getContent());

        $download = $this->get("/api/v1/journal-entries/{$posted->id}/pdf?download=1");
        $download->assertOk();
        $this->assertSame("attachment; filename={$posted->voucher_no}.pdf", $download->headers->get('Content-Disposition'));
    }
}
