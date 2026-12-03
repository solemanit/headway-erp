<?php

namespace Tests\Unit\Security;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The seeded permission matrix and default roles must match config/permissions.php
 * (docs/ARCHITECTURE.md §5).
 */
class PermissionSeederMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function allConfiguredPermissions(): array
    {
        $names = [];
        foreach (array_keys(config('permissions.modules')) as $module) {
            foreach (array_keys(config('permissions.actions')) as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }

    /** @return list<string> */
    private function expectedRolePermissions(string $role): array
    {
        $definition = config("permissions.roles.{$role}");
        if ($definition === ['*']) {
            return $this->allConfiguredPermissions();
        }

        $names = [];
        foreach ($definition as $module => $actions) {
            foreach ((array) $actions as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return array_values(array_unique($names));
    }

    public function test_config_describes_27_modules_and_8_actions(): void
    {
        $this->assertCount(27, config('permissions.modules'));
        $this->assertSame(['view', 'create', 'edit', 'delete', 'approve', 'print', 'export', 'manage'], array_keys(config('permissions.actions')));
        $this->assertSame(
            ['Super Admin', 'Administrator', 'Manager', 'Accountant', 'Course Coordinator', 'Instructor', 'Admission Officer', 'Employee'],
            array_keys(config('permissions.roles')),
        );
    }

    public function test_every_role_only_references_configured_modules_and_actions(): void
    {
        $modules = array_keys(config('permissions.modules'));
        $actions = array_keys(config('permissions.actions'));

        foreach (config('permissions.roles') as $role => $definition) {
            if ($definition === ['*']) {
                continue;
            }
            foreach ($definition as $module => $moduleActions) {
                $this->assertContains($module, $modules, "{$role} references unknown module {$module}");
                foreach ((array) $moduleActions as $action) {
                    $this->assertContains($action, $actions, "{$role} references unknown action {$module}.{$action}");
                }
            }
        }
    }

    public function test_seeder_creates_the_full_matrix_and_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(216, Permission::where('guard_name', 'web')->count());
        $this->assertEqualsCanonicalizing($this->allConfiguredPermissions(), Permission::pluck('name')->all());

        foreach (array_keys(config('permissions.roles')) as $roleName) {
            $role = Role::findByName($roleName, 'web');
            $this->assertEqualsCanonicalizing(
                $this->expectedRolePermissions($roleName),
                $role->permissions->pluck('name')->all(),
                "Permissions of {$roleName} differ from config/permissions.php",
            );
        }
    }

    public function test_documented_role_highlights(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $manager = Role::findByName('Manager', 'web');
        $this->assertTrue($manager->hasPermissionTo('users.view'));
        $this->assertTrue($manager->hasPermissionTo('expenses.approve'));
        $this->assertFalse($manager->hasPermissionTo('courses.delete'));
        $this->assertFalse($manager->hasPermissionTo('users.manage'));

        $accountant = Role::findByName('Accountant', 'web');
        $this->assertTrue($accountant->hasPermissionTo('accounting_periods.manage'));
        $this->assertTrue($accountant->hasPermissionTo('journal_entries.approve'));
        $this->assertFalse($accountant->hasPermissionTo('payments.approve'));

        $this->assertSame(4, Role::findByName('Employee', 'web')->permissions()->count());
    }

    public function test_seeder_is_idempotent_and_keeps_ui_customisations(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $instructor = Role::findByName('Instructor', 'web');
        $instructor->givePermissionTo('reports.view');
        Role::findByName('Administrator', 'web')->revokePermissionTo('settings.manage');

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(216, Permission::count());
        $this->assertSame(8, Role::count());
        $this->assertTrue($instructor->fresh()->hasPermissionTo('reports.view'), 'Customised default roles are not reset.');
        $this->assertTrue(Role::findByName('Administrator', 'web')->hasPermissionTo('settings.manage'), "'*' roles are always re-synced.");
    }
}
