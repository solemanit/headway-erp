<?php

namespace Database\Factories;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A debit line on a (new, draft) journal entry by default. Lines can only be
 * created while their entry is a draft.
 *
 * @extends Factory<JournalLine>
 */
class JournalLineFactory extends Factory
{
    /** Position offset within one create()/make() call, so count(n) yields increasing line numbers. */
    private int $batchOffset = 0;

    public function definition(): array
    {
        return [
            'journal_entry_id' => JournalEntry::factory(),
            'line_no' => fn (array $attributes) => (int) JournalLine::query()
                ->where('journal_entry_id', $attributes['journal_entry_id'])->max('line_no') + ++$this->batchOffset,
            'account_id' => Account::factory()->expense(),
            'debit' => Money::of(fake()->numberBetween(5, 500) * 100),
            'credit' => '0.00',
            'description' => null,
            'student_id' => null,
        ];
    }

    public function debit(int|float|string $amount): static
    {
        return $this->state(['debit' => Money::of($amount), 'credit' => '0.00']);
    }

    public function credit(int|float|string $amount): static
    {
        return $this->state(['debit' => '0.00', 'credit' => Money::of($amount)]);
    }
}
