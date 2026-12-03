<?php

namespace Tests\Unit\Services;

use App\Models\NumberSequence;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    private DocumentNumberService $numbers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->numbers = app(DocumentNumberService::class);
    }

    /** @return array<string, array{string, string, string}> */
    public static function formats(): array
    {
        return [
            'student' => ['student', '2026-12-01', 'HIT-2026-00001'],
            'enrollment' => ['enrollment', '2026-12-01', 'ENR-2026-00001'],
            'invoice' => ['invoice', '2026-12-01', 'INV-2026-000001'],
            'receipt' => ['receipt', '2026-12-01', 'RCT-2026-000001'],
            'transaction' => ['transaction', '2026-12-01', 'TXN-20261201-000001'],
            'expense' => ['expense', '2026-12-01', 'EXP-2026-00001'],
            'journal voucher' => ['voucher_journal', '2026-12-01', 'JV-2026-00001'],
            'payment voucher' => ['voucher_payment', '2026-12-01', 'PV-2026-00001'],
            'receipt voucher' => ['voucher_receipt', '2026-12-01', 'RV-2026-00001'],
            'contra voucher' => ['voucher_contra', '2026-12-01', 'CV-2026-00001'],
            'adjustment voucher' => ['voucher_adjustment', '2026-12-01', 'AV-2026-00001'],
            'employee' => ['employee', '2026-12-01', 'EMP-0001'],
        ];
    }

    #[DataProvider('formats')]
    public function test_first_number_of_each_type_matches_the_contract(string $type, string $date, string $expected): void
    {
        $this->assertSame($expected, $this->numbers->next($type, CarbonImmutable::parse($date)));
    }

    public function test_numbers_increment_per_sequence(): void
    {
        $date = CarbonImmutable::parse('2026-06-15');

        $this->assertSame('INV-2026-000001', $this->numbers->next('invoice', $date));
        $this->assertSame('INV-2026-000002', $this->numbers->next('invoice', $date));
        $this->assertSame('RCT-2026-000001', $this->numbers->next('receipt', $date));
        $this->assertSame('INV-2026-000003', $this->numbers->next('invoice', $date));

        $this->assertSame(3, NumberSequence::query()->where('key', 'invoice:2026')->value('last_number'));
        $this->assertSame(1, NumberSequence::query()->where('key', 'receipt:2026')->value('last_number'));
    }

    public function test_yearly_sequences_reset_each_calendar_year(): void
    {
        $this->assertSame('INV-2026-000001', $this->numbers->next('invoice', CarbonImmutable::parse('2026-12-31')));
        $this->assertSame('INV-2026-000002', $this->numbers->next('invoice', CarbonImmutable::parse('2026-12-31')));
        $this->assertSame('INV-2027-000001', $this->numbers->next('invoice', CarbonImmutable::parse('2027-01-01')));
        // Back-dated documents continue their own year's sequence.
        $this->assertSame('INV-2026-000003', $this->numbers->next('invoice', CarbonImmutable::parse('2026-03-10')));
    }

    public function test_transaction_sequence_resets_daily(): void
    {
        $this->assertSame('TXN-20261201-000001', $this->numbers->next('transaction', CarbonImmutable::parse('2026-12-01 09:00')));
        $this->assertSame('TXN-20261201-000002', $this->numbers->next('transaction', CarbonImmutable::parse('2026-12-01 18:30')));
        $this->assertSame('TXN-20261202-000001', $this->numbers->next('transaction', CarbonImmutable::parse('2026-12-02 08:00')));
    }

    public function test_employee_sequence_never_resets(): void
    {
        $this->assertSame('EMP-0001', $this->numbers->next('employee', CarbonImmutable::parse('2026-12-01')));
        $this->assertSame('EMP-0002', $this->numbers->next('employee', CarbonImmutable::parse('2027-05-01')));
        $this->assertDatabaseHas('number_sequences', ['key' => 'employee', 'last_number' => 2]);
    }

    public function test_defaults_to_today(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00'));

        $this->assertSame('EXP-2026-00001', $this->numbers->next('expense'));
        $this->assertSame('TXN-20261201-000001', $this->numbers->next('transaction'));
    }

    public function test_prefix_comes_from_settings_and_sequence_continues_after_a_change(): void
    {
        $date = CarbonImmutable::parse('2026-12-01');
        $this->assertSame('INV-2026-000001', $this->numbers->next('invoice', $date));

        app(SettingsService::class)->set('invoice_prefix', 'BILL');

        $this->assertSame('BILL-2026-000002', $this->numbers->next('invoice', $date));
        $this->assertSame(1, NumberSequence::query()->count());
    }

    public function test_sequence_value_is_zero_padded_but_never_truncated(): void
    {
        NumberSequence::query()->create(['key' => 'employee', 'last_number' => 9999]);

        $this->assertSame('EMP-10000', $this->numbers->next('employee'));
    }

    public function test_continues_from_an_existing_sequence_row(): void
    {
        NumberSequence::query()->create(['key' => 'student:2026', 'last_number' => 41]);

        $this->assertSame('HIT-2026-00042', $this->numbers->next('student', CarbonImmutable::parse('2026-12-01')));
    }

    public function test_number_is_released_when_the_callers_transaction_rolls_back(): void
    {
        $date = CarbonImmutable::parse('2026-12-01');

        try {
            DB::transaction(function () use ($date): void {
                $this->assertSame('RCT-2026-000001', $this->numbers->next('receipt', $date));

                throw new \RuntimeException('Payment failed.');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame('RCT-2026-000001', $this->numbers->next('receipt', $date));
    }

    public function test_works_inside_the_callers_transaction(): void
    {
        $numbers = DB::transaction(fn () => [
            $this->numbers->next('enrollment', CarbonImmutable::parse('2026-12-01')),
            $this->numbers->next('enrollment', CarbonImmutable::parse('2026-12-01')),
        ]);

        $this->assertSame(['ENR-2026-00001', 'ENR-2026-00002'], $numbers);
    }

    public function test_sequence_keys(): void
    {
        $date = CarbonImmutable::parse('2026-12-01');

        $this->assertSame('invoice:2026', $this->numbers->sequenceKey('invoice', $date));
        $this->assertSame('transaction:20261201', $this->numbers->sequenceKey('transaction', $date));
        $this->assertSame('employee', $this->numbers->sequenceKey('employee', $date));
        $this->assertContains('voucher_contra', $this->numbers->types());
    }

    public function test_unknown_type_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown document number type [quotation].');

        $this->numbers->next('quotation');
    }
}
