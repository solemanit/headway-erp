<?php

namespace App\Models;

use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpenseStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\NormalizesDateColumns;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Operating expense. Pending and rejected expenses are editable and may be
 * (soft) deleted. Integrity guards (BusinessRuleException, HTTP 409):
 *  - an approved expense may only be cancelled (status approved → cancelled),
 *    marked paid (payment_status unpaid → paid with `paid_at`,
 *    `payment_account_id` and, while still unpaid, `payment_method`) and linked
 *    to its journal entries (`journal_entry_id` / `payment_journal_entry_id`, each
 *    set once); `updated_by` may always change;
 *  - a cancelled expense is final: nothing but `updated_by` may change;
 *  - approved and cancelled expenses cannot be deleted.
 *
 * @property int $id
 * @property string $expense_no
 * @property string $title
 * @property int $expense_category_id
 * @property CarbonImmutable $expense_date
 * @property string $amount
 * @property PaymentMethod|null $payment_method
 * @property ExpensePaymentStatus $payment_status
 * @property CarbonImmutable|null $paid_at
 * @property int|null $payment_account_id
 * @property string|null $vendor
 * @property string|null $reference_no
 * @property string|null $description
 * @property string|null $document_path
 * @property string|null $document_name
 * @property string|null $document_mime
 * @property int|null $employee_id
 * @property ExpenseStatus $status
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $rejected_by
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $rejection_reason
 * @property int|null $journal_entry_id
 * @property int|null $payment_journal_entry_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use Auditable, HasCreator, HasFactory, NormalizesDateColumns, SoftDeletes;

    /** Columns an approved expense may still change. */
    private const array MUTABLE_WHEN_APPROVED = [
        'status', 'payment_status', 'paid_at', 'payment_account_id', 'payment_journal_entry_id',
        'journal_entry_id', 'updated_by', 'updated_at',
    ];

    protected $fillable = [
        'expense_no', 'title', 'expense_category_id', 'expense_date', 'amount', 'payment_method',
        'payment_status', 'paid_at', 'payment_account_id', 'vendor', 'reference_no', 'description',
        'document_path', 'document_name', 'document_mime', 'employee_id', 'status', 'approved_by',
        'approved_at', 'rejected_by', 'rejected_at', 'rejection_reason', 'journal_entry_id',
        'payment_journal_entry_id', 'created_by', 'updated_by',
    ];

    protected $attributes = [
        'payment_status' => 'paid',
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'payment_status' => ExpensePaymentStatus::class,
            'paid_at' => 'date',
            'status' => ExpenseStatus::class,
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Expense $expense): void {
            $expense->guardFinalizedExpenseUpdate();
        });

        static::deleting(function (Expense $expense): void {
            $status = ExpenseStatus::tryFrom((string) $expense->getRawOriginal('status'));
            if (in_array($status, [ExpenseStatus::Approved, ExpenseStatus::Cancelled], true)) {
                throw new BusinessRuleException(
                    "Expense {$expense->getRawOriginal('expense_no')} is {$status->value} and cannot be deleted.",
                    409,
                );
            }
        });
    }

    /** @return BelongsTo<ExpenseCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Cash / bank / wallet account the expense is (to be) paid from.
     *
     * @return BelongsTo<Account, $this>
     */
    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    /**
     * Voucher posted on approval (expense.approved).
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * Voucher posted when an approved unpaid expense is paid (expense.paid).
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function paymentJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_journal_entry_id');
    }

    /**
     * All ledger entries sourced from this expense (approval, payment and reversals).
     *
     * @return MorphMany<JournalEntry, $this>
     */
    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /** Pending and rejected expenses can be edited and deleted. */
    public function isEditable(): bool
    {
        return in_array($this->status, [ExpenseStatus::Pending, ExpenseStatus::Rejected], true);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), ExpenseStatus::Approved->value);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function unpaid(Builder $query): void
    {
        $query->where($query->qualifyColumn('payment_status'), ExpensePaymentStatus::Unpaid->value);
    }

    /**
     * Matches expense number, title, vendor or reference number.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';
        $query->where(fn (Builder $q) => $q
            ->where($q->qualifyColumn('expense_no'), 'like', $like)
            ->orWhere($q->qualifyColumn('title'), 'like', $like)
            ->orWhere($q->qualifyColumn('vendor'), 'like', $like)
            ->orWhere($q->qualifyColumn('reference_no'), 'like', $like));
    }

    private function guardFinalizedExpenseUpdate(): void
    {
        $original = ExpenseStatus::tryFrom((string) $this->getRawOriginal('status'));
        if (! in_array($original, [ExpenseStatus::Approved, ExpenseStatus::Cancelled], true)) {
            return;
        }

        $number = $this->getRawOriginal('expense_no');
        $dirty = array_keys($this->getDirty());

        if ($original === ExpenseStatus::Cancelled) {
            $forbidden = array_values(array_diff($dirty, ['updated_by', 'updated_at']));
            if ($forbidden !== []) {
                throw new BusinessRuleException("Expense {$number} is cancelled and can no longer be changed.", 409);
            }

            return;
        }

        $wasUnpaid = $this->getRawOriginal('payment_status') === ExpensePaymentStatus::Unpaid->value;
        $allowed = $wasUnpaid ? [...self::MUTABLE_WHEN_APPROVED, 'payment_method'] : self::MUTABLE_WHEN_APPROVED;
        $forbidden = array_values(array_diff($dirty, $allowed));
        if ($forbidden !== []) {
            throw new BusinessRuleException(
                "Expense {$number} is approved and cannot be edited (".implode(', ', $forbidden).').',
                409,
            );
        }

        if ($this->isDirty('status') && $this->status !== ExpenseStatus::Cancelled) {
            throw new BusinessRuleException("An approved expense can only be cancelled (expense {$number}).", 409);
        }

        if ($this->isDirty('payment_status') && ! ($wasUnpaid && $this->payment_status === ExpensePaymentStatus::Paid)) {
            throw new BusinessRuleException("Expense {$number} can only change from unpaid to paid.", 409);
        }

        foreach (['journal_entry_id', 'payment_journal_entry_id'] as $column) {
            if ($this->isDirty($column) && $this->getRawOriginal($column) !== null) {
                throw new BusinessRuleException("Expense {$number} is already linked to its journal entry ({$column}).", 409);
            }
        }
    }
}
