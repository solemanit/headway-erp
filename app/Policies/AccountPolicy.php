<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

/**
 * Chart of accounts (accounts.* permissions). State rules (system accounts,
 * accounts in use) are enforced by App\Services\Accounting\AccountService (409/422).
 */
class AccountPolicy
{
    /**
     * Permissions that may load the account select boxes: anyone who records
     * vouchers, maps expense categories, records expenses or payments, reads
     * statements or maintains the payment-method account settings.
     */
    private const array OPTION_PERMISSIONS = [
        'accounts.view', 'journal_entries.view', 'journal_entries.create', 'journal_entries.edit',
        'expense_categories.create', 'expense_categories.edit', 'expenses.create', 'expenses.edit',
        'expenses.approve', 'payments.create', 'financial_reports.view', 'settings.manage',
    ];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('accounts.view');
    }

    public function view(User $user, Account $account): bool
    {
        return $user->checkPermissionTo('accounts.view');
    }

    public function options(User $user): bool
    {
        return $user->hasAnyPermission(self::OPTION_PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('accounts.create');
    }

    public function update(User $user, Account $account): bool
    {
        return $user->checkPermissionTo('accounts.edit');
    }

    public function delete(User $user, Account $account): bool
    {
        return $user->checkPermissionTo('accounts.delete');
    }
}
