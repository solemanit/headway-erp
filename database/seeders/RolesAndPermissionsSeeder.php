<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the full module × action permission matrix and the default roles
 * from config/permissions.php. Idempotent: safe to re-run after adding modules.
 * Existing custom role assignments made through the UI are preserved for
 * non-default roles; default roles are synced to the configured matrix only
 * when they are first created (so later UI edits are not overwritten),
 * except Super Admin / Administrator which always receive every permission.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = config('permissions.guard', 'web');
        $actions = array_keys(config('permissions.actions'));
        $modules = array_keys(config('permissions.modules'));

        $allNames = [];
        foreach ($modules as $module) {
            foreach ($actions as $action) {
                $allNames[] = "{$module}.{$action}";
            }
        }

        // Bulk-insert missing permissions (findOrCreate per row is O(n²) because of cache resets).
        $existing = Permission::query()->where('guard_name', $guard)->pluck('name')->all();
        $missing = array_values(array_diff($allNames, $existing));
        $now = now();
        foreach (array_chunk($missing, 100) as $chunk) {
            Permission::query()->insert(array_map(
                fn (string $name) => ['name' => $name, 'guard_name' => $guard, 'created_at' => $now, 'updated_at' => $now],
                $chunk,
            ));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (config('permissions.roles') as $roleName => $definition) {
            $role = Role::where('name', $roleName)->where('guard_name', $guard)->first();
            $isNew = $role === null;
            $role ??= Role::create(['name' => $roleName, 'guard_name' => $guard]);

            $permissions = $this->expand($definition, $allNames, $actions);

            if ($definition === ['*']) {
                $role->syncPermissions($permissions);
            } elseif ($isNew) {
                $role->syncPermissions($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  array<int|string, mixed>  $definition
     * @param  list<string>  $allNames
     * @param  list<string>  $actions
     * @return list<string>
     */
    private function expand(array $definition, array $allNames, array $actions): array
    {
        if ($definition === ['*']) {
            return $allNames;
        }

        $names = [];
        foreach ($definition as $module => $moduleActions) {
            $moduleActions = $moduleActions === '*' ? $actions : (array) $moduleActions;
            foreach ($moduleActions as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return array_values(array_unique($names));
    }
}
