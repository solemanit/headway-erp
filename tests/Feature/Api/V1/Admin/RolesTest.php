<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_authentication_and_roles_view(): void
    {
        $this->assertApiError($this->getJson('/api/v1/roles'), 401);

        $this->actingAsRole('Manager');
        $this->assertApiError($this->getJson('/api/v1/roles'), 403);
    }

    public function test_lists_roles_with_counts_and_flags(): void
    {
        $this->actingAsUserWithPermissions(['roles.view']);
        User::factory()->count(2)->withRoles('Accountant')->create();

        $response = $this->getJson('/api/v1/roles?per_page=100');

        $this->assertApiSuccess($response)->assertJsonPath('meta.total', 8);
        $roles = collect($response->json('data'))->keyBy('name');

        $this->assertSame(2, $roles['Accountant']['users_count']);
        $this->assertSame(Role::findByName('Accountant', 'web')->permissions()->count(), $roles['Accountant']['permissions_count']);
        $this->assertTrue($roles['Accountant']['is_system']);
        $this->assertFalse($roles['Accountant']['is_super_admin']);
        $this->assertTrue($roles['Super Admin']['is_super_admin']);
        $this->assertSame(216, $roles['Administrator']['permissions_count']);
        $this->assertArrayNotHasKey('permissions', $roles['Accountant'], 'Permission names only on show.');
        $this->assertSame(['edit' => false, 'delete' => false, 'manage_permissions' => false], $roles['Accountant']['can']);
    }

    public function test_index_search_and_sort(): void
    {
        $this->actingAsUserWithPermissions(['roles.view']);

        $this->getJson('/api/v1/roles?search=admin')->assertJsonCount(2, 'data'); // Super Admin, Administrator
        $this->getJson('/api/v1/roles?sort=-name')->assertJsonPath('data.0.name', 'Super Admin');
        $this->assertApiError($this->getJson('/api/v1/roles?sort=guard_name'), 400);
    }

    public function test_show_includes_permission_names(): void
    {
        $this->actingAsUserWithPermissions(['roles.view']);
        $role = Role::findByName('Employee', 'web');

        $this->assertApiSuccess($this->getJson("/api/v1/roles/{$role->id}"))
            ->assertJsonPath('data.name', 'Employee')
            ->assertJsonPath('data.permissions', ['attendance.view', 'courses.view', 'dashboard.view', 'notifications.view']);

        $this->assertApiError($this->getJson('/api/v1/roles/99999'), 404);
    }

    public function test_create_role(): void
    {
        $this->actingAsUserWithPermissions(['roles.create']);

        $response = $this->postJson('/api/v1/roles', ['name' => '  Front   Desk ']);

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('data.name', 'Front Desk')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.users_count', 0)
            ->assertJsonPath('data.permissions', []);
        $this->assertSame('web', Role::findByName('Front Desk', 'web')->guard_name);
        $this->assertSame(1, AuditLog::where('event', 'role.created')->count());
    }

    public function test_create_role_validation_and_permission(): void
    {
        $this->actingAsUserWithPermissions(['roles.create']);

        $this->assertApiError($this->postJson('/api/v1/roles', ['name' => 'Accountant']), 422)->assertJsonValidationErrors('name');
        $this->assertApiError($this->postJson('/api/v1/roles', ['name' => '']), 422)->assertJsonValidationErrors('name');

        $this->actingAsUserWithPermissions(['roles.view']);
        $this->assertApiError($this->postJson('/api/v1/roles', ['name' => 'New Role']), 403);
    }

    public function test_rename_custom_role_but_not_system_roles(): void
    {
        $this->actingAsUserWithPermissions(['roles.edit']);
        $custom = Role::create(['name' => 'Front Desk', 'guard_name' => 'web']);

        $this->assertApiSuccess($this->putJson("/api/v1/roles/{$custom->id}", ['name' => 'Reception']))->assertJsonPath('data.name', 'Reception');
        $audit = AuditLog::where('event', 'role.updated')->sole();
        $this->assertSame(['name' => 'Front Desk'], $audit->old_values);

        $system = Role::findByName('Manager', 'web');
        $this->assertApiError($this->putJson("/api/v1/roles/{$system->id}", ['name' => 'Boss']), 422)->assertJsonPath('code', 'system_role');
        $this->putJson("/api/v1/roles/{$system->id}", ['name' => 'Manager'])->assertOk();
        $this->assertSame('Manager', $system->fresh()->name);
    }

    public function test_delete_custom_role(): void
    {
        $this->actingAsUserWithPermissions(['roles.delete']);
        $role = Role::create(['name' => 'Temp', 'guard_name' => 'web']);
        $role->givePermissionTo('courses.view');

        $this->assertApiSuccess($this->deleteJson("/api/v1/roles/{$role->id}"))->assertJsonPath('message', 'Role deleted.');
        $this->assertModelMissing($role);
        $this->assertSame(['name' => 'Temp', 'permissions' => ['courses.view']], AuditLog::where('event', 'role.deleted')->sole()->old_values);
    }

    public function test_cannot_delete_system_roles_or_roles_in_use(): void
    {
        $this->actingAsUserWithPermissions(['roles.delete']);
        $system = Role::findByName('Instructor', 'web');
        $this->assertApiError($this->deleteJson("/api/v1/roles/{$system->id}"), 422)->assertJsonPath('code', 'system_role');

        $inUse = Role::create(['name' => 'In Use', 'guard_name' => 'web']);
        User::factory()->count(2)->withRoles('In Use')->create();
        $this->assertApiError($this->deleteJson("/api/v1/roles/{$inUse->id}"), 409)
            ->assertJsonPath('code', 'role_in_use')
            ->assertJsonPath('message', 'This role is assigned to 2 users. Reassign them before deleting the role.');
        $this->assertModelExists($inUse);

        $this->actingAsUserWithPermissions(['roles.view']);
        $this->assertApiError($this->deleteJson("/api/v1/roles/{$inUse->id}"), 403);
    }

    public function test_update_role_permissions_audits_added_and_removed(): void
    {
        $actor = $this->actingAsRole('Administrator');
        $role = Role::create(['name' => 'Front Desk', 'guard_name' => 'web']);
        $role->givePermissionTo(['students.view', 'courses.view']);
        $member = User::factory()->withRoles('Front Desk')->create();
        $this->assertFalse($member->can('students.create'));

        $response = $this->putJson("/api/v1/roles/{$role->id}/permissions", [
            'permissions' => ['students.view', 'students.create', 'enrollments.view'],
        ]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.permissions', ['enrollments.view', 'students.create', 'students.view'])
            ->assertJsonPath('data.permissions_count', 3);

        $audit = AuditLog::where('event', 'role.permissions_updated')->sole();
        $this->assertSame($actor->id, $audit->user_id);
        $this->assertSame(['added' => ['enrollments.view', 'students.create'], 'removed' => ['courses.view']], $audit->meta);

        $this->assertTrue($member->fresh()->can('students.create'), 'Permission cache is cleared.');
    }

    public function test_super_admin_role_permissions_are_immutable(): void
    {
        $this->actingAsSuperAdmin();
        $role = Role::findByName('Super Admin', 'web');

        $this->assertApiError($this->putJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => []]), 422)
            ->assertJsonPath('code', 'super_admin_role_immutable');
        $this->assertSame(Permission::count(), $role->permissions()->count());
    }

    public function test_update_permissions_validation_and_authorization(): void
    {
        $role = Role::create(['name' => 'Front Desk', 'guard_name' => 'web']);

        $this->actingAsUserWithPermissions(['roles.view', 'roles.edit']);
        $this->assertApiError($this->putJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => ['students.view']]), 403);

        $this->actingAsRole('Administrator');
        $this->assertApiError($this->putJson("/api/v1/roles/{$role->id}/permissions", []), 422)->assertJsonValidationErrors('permissions');
        $this->assertApiError($this->putJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => ['students.fly']]), 422)
            ->assertJsonValidationErrors('permissions.0');
    }

    public function test_cannot_grant_permissions_the_actor_does_not_hold(): void
    {
        $this->actingAsUserWithPermissions(['roles.view', 'roles.manage', 'students.view']);
        $role = Role::create(['name' => 'Front Desk', 'guard_name' => 'web']);

        $this->putJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => ['students.view']])->assertOk();

        $this->assertApiError($this->putJson("/api/v1/roles/{$role->id}/permissions", ['permissions' => ['students.view', 'payments.approve']]), 403)
            ->assertJsonPath('message', 'You cannot change a role that has, or would be granted, permissions you do not have.');
    }
}
