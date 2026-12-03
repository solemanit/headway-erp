<?php

namespace Database\Factories;

use App\Enums\JournalStatus;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Draft journal voucher by default (no lines, zero totals), dated within the
 * last 45 days and attached to the accounting period covering its date
 * (reused when it exists, created open otherwise).
 *
 * posted() only takes effect with create(): lines may only be written while an
 * entry is a draft, so it adds balanced lines (unless withLines() already did)
 * and then switches the entry to posted with matching totals. Voucher numbers
 * use the 50000–99999 range so they never collide with DocumentNumberService.
 *
 * @extends Factory<JournalEntry>
 */
class JournalEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'voucher_type' => VoucherType::Journal,
            'entry_date' => now()->subDays(fake()->numberBetween(0, 45))->toDateString(),
            'voucher_no' => fn (array $attributes) => self::resolveVoucherType($attributes['voucher_type'])->prefix().'-'
                .CarbonImmutable::parse($attributes['entry_date'])->format('Y').'-'.fake()->unique()->numberBetween(50000, 99999),
            'accounting_period_id' => fn (array $attributes) => self::periodIdFor($attributes['entry_date']),
            'reference' => fake()->boolean(40) ? 'REF-'.fake()->numerify('#####') : null,
            'narration' => fake()->randomElement([
                'Being office rent paid for the month.', 'Being course fee collected from students.',
                'Being electricity bill paid to DESCO.', 'Being cash deposited to bank.',
                'Being adjustment of fee waiver approved by management.', 'Being internet bill paid to Link3.',
            ]),
            'status' => JournalStatus::Draft,
            'is_system' => false,
            'source_type' => null,
            'source_id' => null,
            'source_event' => null,
            'total_debit' => '0.00',
            'total_credit' => '0.00',
            'posted_at' => null,
            'posted_by' => null,
            'reversal_of_id' => null,
            'reversed_by_entry_id' => null,
            'reversed_at' => null,
            'reversal_reason' => null,
        ];
    }

    public function voucherType(VoucherType $type): static
    {
        return $this->state(['voucher_type' => $type]);
    }

    public function system(): static
    {
        return $this->state(['is_system' => true]);
    }

    /**
     * Adds the given lines while the entry is still a draft. Each line:
     * ['account' => Account|int, 'debit' => '100.00', 'credit' => '0.00', 'student' => Student|int|null, 'description' => ?string].
     *
     * @param  list<array{account: Account|int, debit?: string, credit?: string, student?: Student|int|null, description?: string|null}>  $lines
     */
    public function withLines(array $lines): static
    {
        return $this->afterCreating(function (JournalEntry $entry) use ($lines): void {
            self::addLines($entry, $lines);
        });
    }

    /**
     * Posts the entry: adds two balanced lines matching the voucher type when the
     * entry has none, then sets status, totals, posted_at and posted_by.
     */
    public function posted(int|float|string|null $amount = null): static
    {
        return $this->afterCreating(function (JournalEntry $entry) use ($amount): void {
            if (! $entry->isDraft()) {
                return;
            }

            if ($entry->lines()->doesntExist()) {
                $value = Money::of($amount ?? fake()->numberBetween(10, 500) * 100);
                [$debitAccount, $creditAccount] = self::accountsFor($entry->voucher_type);

                self::addLines($entry, [
                    ['account' => $debitAccount, 'debit' => $value],
                    ['account' => $creditAccount, 'credit' => $value],
                ]);
            }

            $entry->forceFill([
                'status' => JournalStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $entry->posted_by ?? User::factory()->create()->getKey(),
            ])->save();
        });
    }

    /** @param  list<array{account: Account|int, debit?: string, credit?: string, student?: Student|int|null, description?: string|null}>  $lines */
    private static function addLines(JournalEntry $entry, array $lines): void
    {
        $lineNo = (int) $entry->lines()->max('line_no');
        foreach ($lines as $line) {
            $student = $line['student'] ?? null;
            JournalLine::query()->create([
                'journal_entry_id' => $entry->getKey(),
                'line_no' => ++$lineNo,
                'account_id' => $line['account'] instanceof Account ? $line['account']->getKey() : $line['account'],
                'debit' => Money::of($line['debit'] ?? '0'),
                'credit' => Money::of($line['credit'] ?? '0'),
                'description' => $line['description'] ?? null,
                'student_id' => $student instanceof Student ? $student->getKey() : $student,
            ]);
        }

        self::syncTotals($entry);
    }

    private static function syncTotals(JournalEntry $entry): void
    {
        $lines = $entry->lines()->get(['debit', 'credit']);
        $entry->forceFill([
            'total_debit' => Money::sum($lines->pluck('debit')),
            'total_credit' => Money::sum($lines->pluck('credit')),
        ])->save();
    }

    /** @return array{0: Account, 1: Account} debit account, credit account */
    private static function accountsFor(VoucherType $type): array
    {
        return match ($type) {
            VoucherType::Payment => [Account::factory()->expense()->create(), Account::factory()->cash()->create()],
            VoucherType::Receipt => [Account::factory()->cash()->create(), Account::factory()->income()->create()],
            VoucherType::Contra => [Account::factory()->bank()->create(), Account::factory()->cash()->create()],
            VoucherType::Adjustment => [Account::factory()->income()->create(), Account::factory()->receivable()->create()],
            VoucherType::Journal => [Account::factory()->expense()->create(), Account::factory()->payable()->create()],
        };
    }

    private static function resolveVoucherType(VoucherType|string $type): VoucherType
    {
        return $type instanceof VoucherType ? $type : VoucherType::from($type);
    }

    private static function periodIdFor(mixed $date): int
    {
        $date = CarbonImmutable::parse($date);

        return AccountingPeriod::query()->covering($date)->value('id')
            ?? AccountingPeriod::factory()->forDate($date)->create()->getKey();
    }
}
