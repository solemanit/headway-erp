<?php

namespace App\Models;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasCreator;
use Carbon\CarbonImmutable;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Chart-of-accounts node. Group accounts (`is_group`) only organise the tree
 * and are never posted to. System accounts (`is_system`, seeded by
 * ChartOfAccountsSeeder and referenced by code in config/erp.php) can never be
 * deleted, and their code, type and system flag can never change.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property AccountType $type
 * @property AccountSubType|null $sub_type
 * @property int|null $parent_id
 * @property bool $is_group
 * @property bool $is_system
 * @property bool $is_active
 * @property string|null $description
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use Auditable, HasCreator, HasFactory;

    protected $fillable = [
        'code', 'name', 'type', 'sub_type', 'parent_id', 'is_group', 'is_system', 'is_active',
        'description', 'created_by',
    ];

    protected $attributes = [
        'is_group' => false,
        'is_system' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'sub_type' => AccountSubType::class,
            'is_group' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Account $account): void {
            if (! (bool) $account->getRawOriginal('is_system')) {
                return;
            }

            $locked = array_values(array_intersect(['code', 'type', 'is_system'], array_keys($account->getDirty())));
            if ($locked !== []) {
                throw new BusinessRuleException(
                    "System account {$account->getRawOriginal('code')} cannot change its ".implode(', ', $locked).'.',
                    409,
                );
            }
        });

        static::deleting(function (Account $account): void {
            if ((bool) $account->getRawOriginal('is_system')) {
                throw new BusinessRuleException(
                    "System account {$account->getRawOriginal('code')} cannot be deleted. Deactivate it instead.",
                    409,
                );
            }
        });
    }

    /** @return BelongsTo<Account, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    /** @return HasMany<Account, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id');
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** @return HasMany<ExpenseCategory, $this> */
    public function expenseCategories(): HasMany
    {
        return $this->hasMany(ExpenseCategory::class);
    }

    /**
     * Payments deposited into this account.
     *
     * @return HasMany<Payment, $this>
     */
    public function depositedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'deposit_account_id');
    }

    /**
     * Expenses paid from this account.
     *
     * @return HasMany<Expense, $this>
     */
    public function paidExpenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'payment_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Whether journal lines may be posted to this account. */
    public function isPostable(): bool
    {
        return ! $this->is_group && $this->is_active;
    }

    public function isCashLike(): bool
    {
        return $this->sub_type?->isCashLike() ?? false;
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true);
    }

    /**
     * Active, non-group accounts (valid journal line targets).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function postable(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true)
            ->where($query->qualifyColumn('is_group'), false);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function ofType(Builder $query, AccountType $type): void
    {
        $query->where($query->qualifyColumn('type'), $type->value);
    }

    /**
     * Cash, bank and mobile-wallet accounts.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function cashLike(Builder $query): void
    {
        $query->whereIn(
            $query->qualifyColumn('sub_type'),
            array_map(fn (AccountSubType $subType): string => $subType->value, AccountSubType::cashLike()),
        );
    }

    /**
     * Top-level accounts (no parent).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function roots(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('parent_id'));
    }

    /**
     * Matches account code or name.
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
            ->where($q->qualifyColumn('code'), 'like', $like)
            ->orWhere($q->qualifyColumn('name'), 'like', $like));
    }
}
