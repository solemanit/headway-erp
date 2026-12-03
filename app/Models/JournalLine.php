<?php

namespace App\Models;

use App\Enums\JournalStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\JournalLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A debit or credit line of a journal entry. Lines can only be created, changed
 * or deleted while their entry is a draft (BusinessRuleException, HTTP 409);
 * the entry status is read fresh from the database on every write.
 *
 * @property int $id
 * @property int $journal_entry_id
 * @property int $line_no
 * @property int $account_id
 * @property string $debit
 * @property string $credit
 * @property string|null $description
 * @property int|null $student_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class JournalLine extends Model
{
    /** @use HasFactory<JournalLineFactory> */
    use Auditable, HasFactory;

    protected $fillable = ['journal_entry_id', 'line_no', 'account_id', 'debit', 'credit', 'description', 'student_id'];

    protected $attributes = [
        'debit' => '0.00',
        'credit' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (JournalLine $line): void {
            self::ensureEntryIsDraft($line->journal_entry_id);
        });

        static::updating(function (JournalLine $line): void {
            self::ensureEntryIsDraft($line->getRawOriginal('journal_entry_id'));
            if ($line->isDirty('journal_entry_id')) {
                self::ensureEntryIsDraft($line->journal_entry_id);
            }
        });

        static::deleting(function (JournalLine $line): void {
            self::ensureEntryIsDraft($line->getRawOriginal('journal_entry_id'));
        });
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    private static function ensureEntryIsDraft(mixed $entryId): void
    {
        if ($entryId === null) {
            return;
        }

        $entry = JournalEntry::query()->whereKey($entryId)->first(['id', 'voucher_no', 'status']);
        if ($entry !== null && $entry->getRawOriginal('status') !== JournalStatus::Draft->value) {
            throw new BusinessRuleException(
                "Journal entry {$entry->voucher_no} is {$entry->getRawOriginal('status')}; its lines cannot be changed.",
                409,
            );
        }
    }
}
