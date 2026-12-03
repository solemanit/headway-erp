<?php

namespace App\Policies;

use App\Models\AccountingPeriod;
use App\Models\User;

/**
 * Accounting periods: listing needs accounting_periods.view; generating,
 * closing and reopening periods need accounting_periods.manage.
 */
class AccountingPeriodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('accounting_periods.view');
    }

    public function view(User $user, AccountingPeriod $period): bool
    {
        return $user->checkPermissionTo('accounting_periods.view');
    }

    /** Generate a fiscal year of periods. */
    public function generate(User $user): bool
    {
        return $user->checkPermissionTo('accounting_periods.manage');
    }

    /** Close or reopen a period. */
    public function manage(User $user, AccountingPeriod $period): bool
    {
        return $user->checkPermissionTo('accounting_periods.manage');
    }
}
