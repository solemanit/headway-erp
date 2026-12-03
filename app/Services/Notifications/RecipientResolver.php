<?php

namespace App\Services\Notifications;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Resolves the staff users that should receive a notification
 * (docs/ARCHITECTURE.md §9), e.g. discount approvals go to every user who
 * holds "enrollments.approve".
 */
class RecipientResolver
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    /**
     * Active (non-deleted) users who hold the permission directly, through one of
     * their roles, or are Super Admins.
     *
     * @return Collection<int, User>
     */
    public function usersWithPermission(string $permission): Collection
    {
        $this->assertKnownPermission($permission);

        $guard = (string) config('permissions.guard', 'web');
        $permissionId = $this->registrar->getPermissionClass()::query()
            ->where('name', $permission)
            ->where('guard_name', $guard)
            ->value('id');

        return User::query()
            ->where('status', UserStatus::Active->value)
            ->where(function (Builder $query) use ($permissionId): void {
                $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', User::SUPER_ADMIN_ROLE));

                if ($permissionId !== null) {
                    $query
                        ->orWhereHas('permissions', fn (Builder $permissions) => $permissions->whereKey($permissionId))
                        ->orWhereHas('roles.permissions', fn (Builder $permissions) => $permissions->whereKey($permissionId));
                }
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /** Permission names are "{module}.{action}" from config/permissions.php; anything else is a programming error. */
    private function assertKnownPermission(string $permission): void
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, null);

        $modules = (array) config('permissions.modules', []);
        $actions = (array) config('permissions.actions', []);

        if ($module === null || $action === null || ! array_key_exists($module, $modules) || ! array_key_exists($action, $actions)) {
            throw new InvalidArgumentException("Unknown permission [{$permission}].");
        }
    }
}
