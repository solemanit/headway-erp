<?php

namespace App\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Roles & permission matrix management (roles.* permissions).
 * System roles are the ones defined in config/permissions.php: they cannot be
 * renamed or deleted, and the Super Admin role's permissions are immutable.
 */
class RoleService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PermissionRegistrar $registrar,
    ) {}

    public static function guardName(): string
    {
        return (string) config('permissions.guard', 'web');
    }

    public static function isSystemRole(Role|string $role): bool
    {
        $name = $role instanceof Role ? $role->name : $role;

        return array_key_exists($name, (array) config('permissions.roles', []));
    }

    public static function isSuperAdminRole(Role|string $role): bool
    {
        return ($role instanceof Role ? $role->name : $role) === User::SUPER_ADMIN_ROLE;
    }

    /** @return LengthAwarePaginator<int, Role> */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        $search = trim((string) $search);

        return QueryBuilder::for(
            $this->roleQuery()
                ->withCount(['users', 'permissions'])
                ->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%')),
        )
            ->allowedSorts('name', 'users_count', 'permissions_count', 'created_at')
            ->defaultSort('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(string $name): Role
    {
        $role = DB::transaction(function () use ($name): Role {
            /** @var Role $role */
            $role = Role::create(['name' => trim($name), 'guard_name' => self::guardName()]);
            $this->audit->log('role.created', $role, [], ['name' => $role->name]);

            return $role;
        });

        $this->registrar->forgetCachedPermissions();

        return $this->loadDetails($role);
    }

    public function rename(Role $role, string $name): Role
    {
        $name = trim($name);

        if ($name !== $role->name && self::isSystemRole($role)) {
            throw new BusinessRuleException('System roles cannot be renamed.', 422, ['name' => ['System roles cannot be renamed.']], 'system_role');
        }

        if ($name !== $role->name) {
            DB::transaction(function () use ($role, $name): void {
                $old = $role->name;
                $role->forceFill(['name' => $name])->save();
                $this->audit->log('role.updated', $role, ['name' => $old], ['name' => $name]);
            });

            $this->registrar->forgetCachedPermissions();
        }

        return $this->loadDetails($role);
    }

    public function delete(Role $role): void
    {
        if (self::isSystemRole($role)) {
            throw new BusinessRuleException('System roles cannot be deleted.', 422, [], 'system_role');
        }

        DB::transaction(function () use ($role): void {
            $assigned = $role->users()->count();
            if ($assigned > 0) {
                throw new BusinessRuleException(
                    trans_choice(
                        'This role is assigned to :count user. Reassign it before deleting the role.|This role is assigned to :count users. Reassign them before deleting the role.',
                        $assigned,
                        ['count' => $assigned],
                    ),
                    409,
                    [],
                    'role_in_use',
                );
            }

            $permissions = $role->permissions()->pluck('name')->sort()->values()->all();
            $role->delete();
            $this->audit->log('role.deleted', $role, ['name' => $role->name, 'permissions' => $permissions]);
        });

        $this->registrar->forgetCachedPermissions();
    }

    /**
     * Replaces the role's permissions.
     *
     * @param  list<string>  $permissions  permission names (validated to exist)
     */
    public function syncPermissions(Role $role, array $permissions): Role
    {
        if (self::isSuperAdminRole($role)) {
            throw new BusinessRuleException('The Super Admin role always has every permission and cannot be modified.', 422, [], 'super_admin_role_immutable');
        }

        $permissions = array_values(array_unique($permissions));
        sort($permissions);

        DB::transaction(function () use ($role, $permissions): void {
            $current = $role->permissions()->pluck('name')->sort()->values()->all();

            $role->syncPermissions($permissions);

            $this->audit->log('role.permissions_updated', $role, ['permissions' => $current], ['permissions' => $permissions], [
                'added' => array_values(array_diff($permissions, $current)),
                'removed' => array_values(array_diff($current, $permissions)),
            ]);
        });

        $this->registrar->forgetCachedPermissions();

        return $this->loadDetails($role->unsetRelation('permissions'));
    }

    public function loadDetails(Role $role): Role
    {
        return $role->load('permissions')->loadCount(['users', 'permissions']);
    }

    /**
     * Roles of the application guard. The query is built from a model instance
     * that carries the guard: Spatie otherwise derives a fresh Role's guard from
     * auth.defaults.guard, which `auth:sanctum` switches to "sanctum" (a guard
     * without a user provider), breaking Role::users() in withCount().
     *
     * @return Builder<Role>
     */
    private function roleQuery(): Builder
    {
        return (new Role(['guard_name' => self::guardName()]))
            ->newQuery()
            ->where('guard_name', self::guardName());
    }

    /**
     * Permission matrix for the role editor, built from config/permissions.php:
     * {actions: [{key, label}], groups: [{name, modules: [{key, label, permissions: {action: name}}]}]}
     *
     * @return array{actions: list<array{key: string, label: string}>, groups: list<array{name: string, modules: list<array{key: string, label: string, permissions: array<string, string>}>}>}
     */
    public function permissionMatrix(): array
    {
        /** @var array<string, string> $actions */
        $actions = config('permissions.actions', []);

        /** @var array<string, array{label: string, group: string}> $modules */
        $modules = config('permissions.modules', []);

        $groups = [];
        foreach ($modules as $key => $module) {
            $groups[$module['group']][] = [
                'key' => $key,
                'label' => $module['label'],
                'permissions' => collect(array_keys($actions))->mapWithKeys(fn (string $action) => [$action => "{$key}.{$action}"])->all(),
            ];
        }

        return [
            'actions' => array_values(collect($actions)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->all()),
            'groups' => array_values(collect($groups)->map(fn (array $groupModules, string $name) => ['name' => $name, 'modules' => $groupModules])->all()),
        ];
    }
}
