<?php

namespace App\Policies;

use App\Models\Promotion;
use App\Models\User;

/**
 * Promotions (promotions.*). Super Admins pass through Gate::before.
 * Validating a code for an enrollment is also open to users who can create enrollments.
 */
class PromotionPolicy
{
    private const array VALIDATE_PERMISSIONS = ['promotions.view', 'enrollments.create'];

    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('promotions.view');
    }

    public function view(User $user, Promotion $promotion): bool
    {
        return $user->checkPermissionTo('promotions.view');
    }

    public function validateCode(User $user): bool
    {
        return $user->hasAnyPermission(self::VALIDATE_PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('promotions.create');
    }

    public function update(User $user, Promotion $promotion): bool
    {
        return $user->checkPermissionTo('promotions.edit');
    }

    public function delete(User $user, Promotion $promotion): bool
    {
        return $user->checkPermissionTo('promotions.delete');
    }
}
