<?php

namespace App\Services\Accounting;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use App\Exceptions\BusinessRuleException;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Chart of accounts administration (docs/ARCHITECTURE.md §6.5, §7.6).
 *
 * Rules:
 *  - a child account has the same type as its parent, and the parent is a group account;
 *  - posting (non-group) accounts need a sub-type matching their type; group accounts have none;
 *  - system accounts never change code, type, sub-type, parent or group flag;
 *  - accounts used by automatic postings (config erp.accounts and the payment
 *    method mapping) cannot be deactivated;
 *  - an account with journal lines cannot change type or become a group;
 *    a group with children cannot become a posting account or change type;
 *  - deletion is refused (409) for system accounts and accounts with children,
 *    journal lines or references from expense categories, payments or expenses
 *    (deactivate them instead).
 */
class AccountService
{
    private const int OPTIONS_LIMIT = 50;

    public function __construct(
        private readonly AccountResolver $resolver,
        private readonly FinancialStatementService $statements,
    ) {}

    /** @return LengthAwarePaginator<int, Account> */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(Account::query()->with('parent:id,code,name')->withCount(['children', 'lines']))
            ->allowedFilters(
                AllowedFilter::exact('type'),
                AllowedFilter::exact('sub_type'),
                AllowedFilter::exact('parent_id'),
                AllowedFilter::callback('is_group', fn (Builder $query, mixed $value) => $query->where('is_group', self::truthy($value))),
                AllowedFilter::callback('is_active', fn (Builder $query, mixed $value) => $query->where('is_active', self::truthy($value))),
                AllowedFilter::callback('is_system', fn (Builder $query, mixed $value) => $query->where('is_system', self::truthy($value))),
            )
            ->allowedSorts('code', 'name', 'type', 'created_at')
            ->defaultSort('code')
            ->search($search)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Active accounts for select boxes (max 50, code order).
     *
     * @param  array{search?: string|null, postable?: bool, cash_like?: bool, type?: string|null, sub_type?: list<string>|string|null, is_group?: bool|null}  $filters
     * @return Collection<int, Account>
     */
    public function options(array $filters): Collection
    {
        return Account::query()
            ->active()
            ->when($filters['postable'] ?? false, fn (Builder $query) => $query->postable())
            ->when($filters['cash_like'] ?? false, fn (Builder $query) => $query->cashLike())
            ->when(($filters['type'] ?? null) !== null, fn (Builder $query) => $query->where('type', $filters['type']))
            ->when(($filters['sub_type'] ?? null) !== null, fn (Builder $query) => $query->whereIn('sub_type', (array) $filters['sub_type']))
            ->when(($filters['is_group'] ?? null) !== null, fn (Builder $query) => $query->where('is_group', (bool) $filters['is_group']))
            ->search($filters['search'] ?? null)
            ->orderBy('code')
            ->limit(self::OPTIONS_LIMIT)
            ->get(['id', 'code', 'name', 'type', 'sub_type', 'is_group', 'parent_id']);
    }

    /**
     * The chart of accounts as a nested tree (code order). With balances, every
     * node carries its ledger balance as of $asOf on its normal side; a group's
     * balance is the sum of its children.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(bool $withBalances = false, CarbonInterface|string|null $asOf = null, bool $includeInactive = true): array
    {
        $accounts = Account::query()
            ->when(! $includeInactive, fn (Builder $query) => $query->active())
            ->orderBy('code')
            ->get();

        $totals = $withBalances ? $this->statements->totalsByAccount(null, $asOf ?? today()) : [];
        $ids = $accounts->pluck('id')->flip();
        $children = $accounts->groupBy(fn (Account $account): int => $account->parent_id !== null && $ids->has($account->parent_id) ? $account->parent_id : 0);

        $build = function (int $parentId, array $trail) use (&$build, $children, $withBalances, $totals): array {
            $nodes = [];

            foreach ($children->get($parentId, collect()) as $account) {
                if (isset($trail[$account->id])) {
                    continue; // defensive: never loop on corrupted parent links
                }

                $childNodes = $build($account->id, $trail + [$account->id => true]);
                $node = [
                    'id' => $account->id,
                    'code' => $account->code,
                    'name' => $account->name,
                    'label' => $account->code.' · '.$account->name,
                    'type' => $account->type->value,
                    'type_label' => $account->type->label(),
                    'sub_type' => $account->sub_type?->value,
                    'sub_type_label' => $account->sub_type?->label(),
                    'parent_id' => $account->parent_id,
                    'is_group' => $account->is_group,
                    'is_system' => $account->is_system,
                    'is_active' => $account->is_active,
                    'normal_balance' => $account->type->normalBalance(),
                ];

                if ($withBalances) {
                    $node['balance'] = $account->is_group
                        ? Money::sum(array_column($childNodes, 'balance'))
                        : $this->naturalBalance($account, $totals[$account->id] ?? null);
                }

                $node['children'] = $childNodes;
                $nodes[] = $node;
            }

            return $nodes;
        };

        return $build(0, []);
    }

    /**
     * @param  array{code: string, name: string, type: string, sub_type?: string|null, parent_id?: int|null, is_group?: bool, is_active?: bool, description?: string|null}  $data
     */
    public function create(array $data): Account
    {
        return DB::transaction(function () use ($data): Account {
            $type = AccountType::from($data['type']);
            $isGroup = (bool) ($data['is_group'] ?? false);
            $subType = $this->subType($type, $isGroup, $data['sub_type'] ?? null);
            $parentId = $this->validParentId($data['parent_id'] ?? null, $type, null);

            $account = Account::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'type' => $type,
                'sub_type' => $subType,
                'parent_id' => $parentId,
                'is_group' => $isGroup,
                'is_system' => false,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'description' => $data['description'] ?? null,
            ]);

            return $account->load('parent:id,code,name')->loadCount(['children', 'lines']);
        }, 3);
    }

    /**
     * @param  array{code: string, name: string, type: string, sub_type?: string|null, parent_id?: int|null, is_group?: bool, is_active?: bool, description?: string|null}  $data
     */
    public function update(Account $account, array $data): Account
    {
        return DB::transaction(function () use ($account, $data): Account {
            $locked = Account::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();

            $type = AccountType::from($data['type']);
            $isGroup = (bool) ($data['is_group'] ?? $locked->is_group);
            $subType = $this->subType($type, $isGroup, $data['sub_type'] ?? null);
            $parentId = $this->validParentId($data['parent_id'] ?? null, $type, $locked);
            $isActive = (bool) ($data['is_active'] ?? $locked->is_active);

            if ($locked->is_system) {
                $this->ensureSystemStructureUnchanged($locked, $data['code'], $type, $subType, $parentId, $isGroup);
            }

            $hasLines = JournalLine::query()->where('account_id', $locked->getKey())->exists();
            $hasChildren = Account::query()->where('parent_id', $locked->getKey())->exists();

            if ($type !== $locked->type && ($hasLines || $hasChildren)) {
                throw new BusinessRuleException(
                    'The type of an account with '.($hasLines ? 'journal lines' : 'child accounts').' cannot be changed.',
                    422,
                    ['type' => ['The type of an account with '.($hasLines ? 'journal lines' : 'child accounts').' cannot be changed.']],
                );
            }

            if ($isGroup && ! $locked->is_group && ($hasLines || $this->isReferenced($locked))) {
                throw new BusinessRuleException(
                    'An account that has been posted to or is in use cannot become a group account.',
                    422,
                    ['is_group' => ['An account that has been posted to or is in use cannot become a group account.']],
                );
            }

            if (! $isGroup && $locked->is_group && $hasChildren) {
                throw new BusinessRuleException(
                    'A group account with child accounts cannot become a posting account.',
                    422,
                    ['is_group' => ['A group account with child accounts cannot become a posting account.']],
                );
            }

            if (! $isActive && $locked->is_active && in_array($locked->code, $this->resolver->reservedCodes(), true)) {
                throw new BusinessRuleException(
                    "Account {$locked->code} · {$locked->name} is used by automatic postings and cannot be deactivated.",
                    422,
                    ['is_active' => ['This account is used by automatic postings and cannot be deactivated.']],
                );
            }

            $locked->fill([
                'code' => $data['code'],
                'name' => $data['name'],
                'type' => $type,
                'sub_type' => $subType,
                'parent_id' => $parentId,
                'is_group' => $isGroup,
                'is_active' => $isActive,
                'description' => $data['description'] ?? null,
            ])->save();

            return $locked->load('parent:id,code,name')->loadCount(['children', 'lines']);
        }, 3);
    }

    /** Deletes an unused, non-system account (409 otherwise). */
    public function delete(Account $account): void
    {
        DB::transaction(function () use ($account): void {
            $locked = Account::query()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $label = "{$locked->code} · {$locked->name}";

            if ($locked->is_system) {
                throw new BusinessRuleException("System account {$label} cannot be deleted. Deactivate it instead.", 409, [], 'account_system');
            }

            if (Account::query()->where('parent_id', $locked->getKey())->exists()) {
                throw new BusinessRuleException("Account {$label} has child accounts and cannot be deleted.", 409, [], 'account_has_children');
            }

            if (JournalLine::query()->where('account_id', $locked->getKey())->exists()) {
                throw new BusinessRuleException("Account {$label} has journal lines and cannot be deleted. Deactivate it instead.", 409, [], 'account_has_lines');
            }

            if ($this->isReferenced($locked)) {
                throw new BusinessRuleException(
                    "Account {$label} is used by expense categories, payments or expenses and cannot be deleted. Deactivate it instead.",
                    409,
                    [],
                    'account_in_use',
                );
            }

            $locked->delete();
        }, 3);
    }

    /** Ledger balance (normal side) of an account; group accounts include their descendants. */
    public function balance(Account $account, CarbonInterface|string|null $asOf = null): string
    {
        return $this->statements->accountBalance($account, $asOf);
    }

    private function ensureSystemStructureUnchanged(Account $account, string $code, AccountType $type, ?AccountSubType $subType, ?int $parentId, bool $isGroup): void
    {
        $changed = array_keys(array_filter([
            'code' => $code !== $account->code,
            'type' => $type !== $account->type,
            'sub_type' => $subType !== $account->sub_type,
            'parent' => $parentId !== $account->parent_id,
            'group flag' => $isGroup !== $account->is_group,
        ]));

        if ($changed !== []) {
            throw new BusinessRuleException(
                "System account {$account->code} cannot change its ".implode(', ', $changed).'.',
                409,
                [],
                'account_system',
            );
        }
    }

    private function subType(AccountType $type, bool $isGroup, mixed $value): ?AccountSubType
    {
        if ($isGroup) {
            return null;
        }

        $subType = $value instanceof AccountSubType ? $value : AccountSubType::tryFrom((string) $value);
        if ($subType === null) {
            throw new BusinessRuleException('A posting account needs a sub-type.', 422, ['sub_type' => ['The sub type field is required for posting accounts.']]);
        }

        if ($subType->accountType() !== $type) {
            throw new BusinessRuleException(
                "The sub-type {$subType->label()} does not belong to the {$type->label()} type.",
                422,
                ['sub_type' => ["The sub-type {$subType->label()} does not belong to the {$type->label()} type."]],
            );
        }

        return $subType;
    }

    /** Validates the parent (group, same type, no cycle) and returns its id. */
    private function validParentId(mixed $parentId, AccountType $type, ?Account $account): ?int
    {
        if ($parentId === null || $parentId === '') {
            return null;
        }

        $parent = Account::query()->find((int) $parentId);
        $error = match (true) {
            $parent === null => 'The selected parent account does not exist.',
            ! $parent->is_group => 'The parent must be a group account.',
            $parent->type !== $type => "A {$type->label()} account must be placed under a {$type->label()} group.",
            $account !== null && $this->isSelfOrDescendant($parent, $account) => 'An account cannot be placed under itself or one of its descendants.',
            default => null,
        };

        if ($error !== null) {
            throw new BusinessRuleException($error, 422, ['parent_id' => [$error]]);
        }

        return $parent->getKey();
    }

    private function isSelfOrDescendant(Account $candidate, Account $account): bool
    {
        $current = $candidate;
        $seen = [];

        while ($current !== null && ! isset($seen[$current->getKey()])) {
            if ($current->getKey() === $account->getKey()) {
                return true;
            }

            $seen[$current->getKey()] = true;
            $current = $current->parent_id === null ? null : Account::query()->find($current->parent_id);
        }

        return false;
    }

    private function isReferenced(Account $account): bool
    {
        return ExpenseCategory::withTrashed()->where('account_id', $account->getKey())->exists()
            || Payment::query()->where('deposit_account_id', $account->getKey())->exists()
            || Expense::withTrashed()->where('payment_account_id', $account->getKey())->exists();
    }

    /** @param  array{debit: string, credit: string}|null  $totals */
    private function naturalBalance(Account $account, ?array $totals): string
    {
        $net = $totals === null ? Money::zero() : Money::sub($totals['debit'], $totals['credit']);

        return $account->type->isDebitNormal() ? $net : Money::negate($net);
    }

    private static function truthy(mixed $value): bool
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
