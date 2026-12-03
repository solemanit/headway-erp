<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class AuditLogApiTest extends TestCase
{
    use RefreshDatabase;

    private User $accountant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRolesAndPermissions();
        $this->accountant = User::factory()->create(['name' => 'Ayesha Accountant', 'email' => 'ayesha@example.test']);
        $this->manager = User::factory()->create(['name' => 'Mahmud Manager', 'email' => 'mahmud@example.test']);
    }

    // ------------------------------------------------------ authorization

    public function test_requires_authentication(): void
    {
        $log = $this->entry('invoice.cancelled', 'App\\Models\\Invoice', 12);

        $this->assertApiError($this->getJson('/api/v1/audit-logs'), 401);
        $this->assertApiError($this->getJson("/api/v1/audit-logs/{$log->id}"), 401);
        $this->assertApiError($this->getJson('/api/v1/audit-logs/export?format=xlsx'), 401);
    }

    public function test_requires_audit_logs_view(): void
    {
        $log = $this->entry('invoice.cancelled', 'App\\Models\\Invoice', 12);
        $this->actingAsRole('Accountant');

        $this->assertApiError($this->getJson('/api/v1/audit-logs'), 403);
        $this->assertApiError($this->getJson("/api/v1/audit-logs/{$log->id}"), 403);
    }

    public function test_export_requires_audit_logs_export(): void
    {
        $this->actingAsRole('Manager');

        $this->assertApiSuccess($this->getJson('/api/v1/audit-logs'));
        $this->assertApiError($this->getJson('/api/v1/audit-logs/export?format=xlsx'), 403);
    }

    // ------------------------------------------------------ listing

    public function test_lists_entries_newest_first_with_user_and_subject(): void
    {
        $this->actingAsUserWithPermissions(['audit_logs.view']);
        $this->entry('payment.voided', 'App\\Models\\Payment', 5, $this->accountant, '2026-11-01 09:00:00', ['status' => 'completed'], ['status' => 'voided'], ['reason' => 'Duplicate']);
        $this->entry('invoice.cancelled', 'App\\Models\\Invoice', 12, $this->manager, '2026-11-20 15:30:00');

        $response = $this->assertApiSuccess($this->getJson('/api/v1/audit-logs?filter[event]=payment.voided,invoice.cancelled'));

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.event', 'invoice.cancelled')
            ->assertJsonPath('data.1.event', 'payment.voided')
            ->assertJsonPath('data.1.event_label', 'Payment Voided')
            ->assertJsonPath('data.1.auditable_type', 'Payment')
            ->assertJsonPath('data.1.auditable_id', 5)
            ->assertJsonPath('data.1.subject', 'Payment #5')
            ->assertJsonPath('data.1.user', ['id' => $this->accountant->id, 'name' => 'Ayesha Accountant', 'email' => 'ayesha@example.test'])
            ->assertJsonPath('data.1.old_values', ['status' => 'completed'])
            ->assertJsonPath('data.1.new_values', ['status' => 'voided'])
            ->assertJsonPath('data.1.meta', ['reason' => 'Duplicate'])
            ->assertJsonPath('data.1.ip_address', '10.0.0.7');

        $this->assertSame(
            CarbonImmutable::parse('2026-11-01 09:00:00')->toIso8601String(),
            $response->json('data.1.created_at'),
        );
    }

    public function test_crud_events_written_by_the_auditable_trait_are_listed(): void
    {
        $this->actingAsRole('Administrator');

        $response = $this->assertApiSuccess($this->getJson('/api/v1/audit-logs?filter[auditable_type]=User&filter[event]=created'));

        // The two users from setUp and the acting admin.
        $response->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.auditable_type', 'User');
    }

    public function test_filters(): void
    {
        $this->actingAsRole('Administrator');
        $cancelled = $this->entry('invoice.cancelled', 'App\\Models\\Invoice', 12, $this->manager, '2026-11-20 15:30:00');
        $voided = $this->entry('payment.voided', 'App\\Models\\Payment', 5, $this->accountant, '2026-11-01 09:00:00');
        $posted = $this->entry('journal.posted', 'App\\Models\\JournalEntry', 77, $this->accountant, '2026-10-15 23:59:59');
        $system = $this->entry('installments.marked_overdue', null, null, null, '2026-11-21 00:30:00');

        $this->assertIds([$voided, $posted], "filter[user_id]={$this->accountant->id}&filter[event]=payment.voided,journal.posted,invoice.cancelled");
        $this->assertIds([$cancelled], 'filter[event]=invoice.cancelled');
        $this->assertIds([$posted], 'filter[auditable_type]=journal_entry');
        $this->assertIds([$posted], 'filter[auditable_type]=JournalEntry');
        $this->assertIds([$cancelled, $voided], 'filter[auditable_type]=Invoice,payment');
        $this->assertIds([$cancelled], 'filter[auditable_type]=Invoice&filter[auditable_id]=12');
        $this->assertIds([$system, $cancelled, $voided], 'filter[date_from]=2026-11-01&filter[date_to]=2026-11-21');
        $this->assertIds([$posted], 'filter[date_to]=2026-10-15&filter[event]=journal.posted,invoice.cancelled');
    }

    public function test_search(): void
    {
        $this->actingAsRole('Administrator');
        $cancelled = $this->entry('invoice.cancelled', 'App\\Models\\Invoice', 12, $this->manager, '2026-11-20 15:30:00');
        $voided = $this->entry('payment.voided', 'App\\Models\\Payment', 5, $this->accountant, '2026-11-01 09:00:00');

        $this->assertIds([$cancelled], 'search=invoice.can');
        $this->assertIds([$voided], 'search=Ayesha&filter[event]=payment.voided,invoice.cancelled');
        $this->assertIds([$voided], 'filter[search]=voided');
        $this->assertIds([$cancelled], 'search=Invoice&filter[event]=payment.voided,invoice.cancelled');
    }

    public function test_sorting(): void
    {
        $this->actingAsRole('Administrator');
        $b = $this->entry('b.event', null, null, null, '2026-11-02 10:00:00');
        $a = $this->entry('a.event', null, null, null, '2026-11-01 10:00:00');

        $this->assertIds([$a, $b], 'filter[event]=a.event,b.event&sort=created_at');
        $this->assertIds([$a, $b], 'filter[event]=a.event,b.event&sort=event');
        $this->assertIds([$b, $a], 'filter[event]=a.event,b.event&sort=-event');
    }

    public function test_invalid_filters_and_sorts_are_rejected(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->getJson('/api/v1/audit-logs?filter[date_from]=01-11-2026'), 422)
            ->assertJsonValidationErrors('filter.date_from');
        $this->assertApiError($this->getJson('/api/v1/audit-logs?filter[date_to]=2026-02-31'), 422)
            ->assertJsonValidationErrors('filter.date_to');
        $this->assertApiError($this->getJson('/api/v1/audit-logs?filter[password]=x'), 400);
        $this->assertApiError($this->getJson('/api/v1/audit-logs?sort=user_agent'), 400);
    }

    public function test_pagination(): void
    {
        $this->actingAsRole('Administrator');
        foreach (range(1, 5) as $i) {
            $this->entry('bulk.event', null, null, null, "2026-11-0{$i} 10:00:00");
        }

        $this->assertApiSuccess($this->getJson('/api/v1/audit-logs?filter[event]=bulk.event&per_page=2&page=3'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2);
    }

    // ------------------------------------------------------ show

    public function test_show(): void
    {
        $this->actingAsUserWithPermissions(['audit_logs.view']);
        $log = $this->entry('invoice.adjusted', 'App\\Models\\Invoice', 3, $this->accountant, '2026-11-20 15:30:00', ['total_amount' => '1000.00'], ['total_amount' => '900.00']);

        $this->assertApiSuccess($this->getJson("/api/v1/audit-logs/{$log->id}"))
            ->assertJsonPath('data.id', $log->id)
            ->assertJsonPath('data.event_label', 'Invoice Adjusted')
            ->assertJsonPath('data.subject', 'Invoice #3')
            ->assertJsonPath('data.user.name', 'Ayesha Accountant')
            ->assertJsonPath('data.old_values.total_amount', '1000.00')
            ->assertJsonPath('data.new_values.total_amount', '900.00')
            ->assertJsonPath('data.user_agent', 'PHPUnit')
            ->assertJsonPath('data.url', 'http://localhost/api/v1/invoices/3/adjustments');
    }

    public function test_show_entry_without_user_or_subject(): void
    {
        $this->actingAsRole('Administrator');
        $log = $this->entry('installments.marked_overdue', null, null, null);

        $this->assertApiSuccess($this->getJson("/api/v1/audit-logs/{$log->id}"))
            ->assertJsonPath('data.user', null)
            ->assertJsonPath('data.auditable_type', null)
            ->assertJsonPath('data.subject', null);
    }

    public function test_show_missing_entry(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->getJson('/api/v1/audit-logs/999999'), 404);
    }

    // ------------------------------------------------------ export

    public function test_export_xlsx_respects_filters(): void
    {
        $this->actingAsRole('Administrator');
        $this->entry('invoice.cancelled', 'App\\Models\\Invoice', 12, $this->manager, '2026-11-20 15:30:00', ['status' => 'unpaid'], ['status' => 'cancelled']);
        $this->entry('payment.voided', 'App\\Models\\Payment', 5, $this->accountant, '2026-11-01 09:00:00');

        $response = $this->get('/api/v1/audit-logs/export?format=xlsx&filter[event]=invoice.cancelled');

        $response->assertOk();
        $base = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $base);
        $this->assertStringContainsString('attachment; filename=audit-logs-', (string) $response->headers->get('Content-Disposition'));

        $sheet = IOFactory::load($base->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(['Date & Time', 'User', 'Event', 'Subject', 'Changed Fields', 'IP Address'], $sheet->rangeToArray('A1:F1')[0]);
        $this->assertSame(2, $sheet->getHighestRow());
        $this->assertSame('Mahmud Manager', $sheet->getCell('B2')->getValue());
        $this->assertSame('invoice.cancelled', $sheet->getCell('C2')->getValue());
        $this->assertSame('Invoice #12', $sheet->getCell('D2')->getValue());
        $this->assertSame('status', $sheet->getCell('E2')->getValue());
        $this->assertSame('10.0.0.7', $sheet->getCell('F2')->getValue());
    }

    public function test_export_pdf(): void
    {
        $this->actingAsRole('Administrator');
        $this->entry('invoice.cancelled', 'App\\Models\\Invoice', 12, $this->manager, '2026-11-20 15:30:00');

        $response = $this->get('/api/v1/audit-logs/export?format=pdf&filter[date_from]=2026-11-01&search=invoice');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename=audit-logs-', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_export_rejects_unknown_formats(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->getJson('/api/v1/audit-logs/export?format=csv'), 422)
            ->assertJsonValidationErrors('format');
    }

    public function test_export_enforces_the_row_limit(): void
    {
        $this->actingAsRole('Administrator');
        config(['erp.exports.pdf_max_rows' => 2]);
        foreach (range(1, 3) as $i) {
            $this->entry('bulk.event', null, null, null, "2026-11-0{$i} 10:00:00");
        }

        $this->assertApiError($this->getJson('/api/v1/audit-logs/export?format=pdf&filter[event]=bulk.event'), 422)
            ->assertJsonPath('code', 'export_too_large');
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $meta
     */
    private function entry(
        string $event,
        ?string $type,
        ?int $id,
        ?User $user = null,
        string $at = '2026-11-20 12:00:00',
        array $old = [],
        array $new = [],
        array $meta = [],
    ): AuditLog {
        $this->travelTo(CarbonImmutable::parse($at));

        try {
            return AuditLog::query()->create([
                'user_id' => $user?->id,
                'event' => $event,
                'auditable_type' => $type,
                'auditable_id' => $id,
                'old_values' => $old === [] ? null : $old,
                'new_values' => $new === [] ? null : $new,
                'meta' => $meta === [] ? null : $meta,
                'ip_address' => '10.0.0.7',
                'user_agent' => 'PHPUnit',
                'url' => $type === null ? null : 'http://localhost/api/v1/invoices/3/adjustments',
            ]);
        } finally {
            $this->travelBack();
        }
    }

    /** @param  list<AuditLog>  $expected */
    private function assertIds(array $expected, string $query): void
    {
        $response = $this->assertApiSuccess($this->getJson('/api/v1/audit-logs?'.$query));

        $this->assertSame(
            array_map(fn (AuditLog $log) => $log->id, $expected),
            array_column($response->json('data'), 'id'),
            "Query: {$query}",
        );
    }
}
