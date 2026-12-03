<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsersManagementTest extends TestCase
{
    use RefreshDatabase;

    private function newUser(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sadia Islam',
            'email' => 'Sadia@HeadwayIT.test',
            'phone' => '01711223344',
            'password' => 'Sadia-Passw0rd!',
        ], $overrides);
    }

    public function test_admin_can_create_a_user_with_roles(): void
    {
        $this->actingAsRole('Administrator');

        $response = $this->postJson('/api/v1/users', $this->newUser(['roles' => ['Accountant', 'Employee']]));

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'User created successfully.')
            ->assertJsonPath('data.email', 'sadia@headwayit.test')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.roles', ['Accountant', 'Employee']);

        $user = User::where('email', 'sadia@headwayit.test')->sole();
        $this->assertTrue(Hash::check('Sadia-Passw0rd!', $user->password));
        $this->assertTrue($user->hasRole('Accountant'));

        $this->assertSame(1, AuditLog::where('event', 'created')->where('auditable_id', $user->id)->count());
        $roleAudit = AuditLog::where('event', 'user.roles_updated')->sole();
        $this->assertSame(['added' => ['Accountant', 'Employee'], 'removed' => []], $roleAudit->meta);
        $this->assertSame('********', AuditLog::where('event', 'created')->where('auditable_id', $user->id)->sole()->new_values['password']);
    }

    public function test_user_can_be_created_inactive_without_roles(): void
    {
        $this->actingAsUserWithPermissions(['users.create']);

        $this->postJson('/api/v1/users', $this->newUser(['status' => 'inactive']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonPath('data.roles', []);
    }

    public function test_assigning_roles_on_create_requires_users_manage(): void
    {
        $this->actingAsUserWithPermissions(['users.create']);

        $this->assertApiError($this->postJson('/api/v1/users', $this->newUser(['roles' => ['Employee']])), 403);
        $this->assertDatabaseMissing('users', ['email' => 'sadia@headwayit.test']);
    }

    public function test_only_a_super_admin_can_assign_the_super_admin_role(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->postJson('/api/v1/users', $this->newUser(['roles' => ['Super Admin']])), 403)
            ->assertJsonPath('message', 'Only a Super Admin can assign the Super Admin role.');

        $this->actingAsSuperAdmin();
        $this->postJson('/api/v1/users', $this->newUser(['roles' => ['Super Admin']]))
            ->assertCreated()
            ->assertJsonPath('data.is_super_admin', true);
    }

    public function test_roles_granting_permissions_the_actor_lacks_cannot_be_assigned(): void
    {
        $this->actingAsUserWithPermissions(['users.create', 'users.manage', 'users.view']);

        $this->assertApiError($this->postJson('/api/v1/users', $this->newUser(['roles' => ['Accountant']])), 403)
            ->assertJsonPath('message', 'You cannot assign a role that grants permissions you do not have.');
    }

    public function test_store_validation(): void
    {
        $this->seedRolesAndPermissions();
        User::factory()->create(['email' => 'taken@headwayit.test']);
        $this->actingAsRole('Administrator');

        $response = $this->postJson('/api/v1/users', [
            'name' => '',
            'email' => 'TAKEN@headwayit.test',
            'phone' => 'letters',
            'password' => 'short',
            'status' => 'banned',
            'roles' => ['Nope'],
        ]);

        $this->assertApiError($response, 422)
            ->assertJsonValidationErrors(['name', 'email', 'phone', 'password', 'status', 'roles.0']);
        $this->assertSame('The selected role Nope does not exist.', $response->json('errors')['roles.0'][0]);
        $this->assertSame('The email has already been taken.', $response->json('errors.email.0'));
    }

    public function test_store_requires_users_create(): void
    {
        $this->actingAsUserWithPermissions(['users.view']);

        $this->assertApiError($this->postJson('/api/v1/users', $this->newUser()), 403);
    }

    public function test_user_can_be_updated(): void
    {
        $this->actingAsUserWithPermissions(['users.edit']);
        $user = User::factory()->create(['email' => 'old@headwayit.test']);

        $response = $this->putJson("/api/v1/users/{$user->id}", [
            'name' => 'Renamed', 'email' => 'NEW@headwayit.test', 'phone' => null,
        ]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.email', 'new@headwayit.test')
            ->assertJsonPath('data.phone', null);

        $audit = AuditLog::where('event', 'updated')->where('auditable_id', $user->id)->sole();
        $this->assertSame('old@headwayit.test', $audit->old_values['email']);
    }

    public function test_update_ignores_status_and_password_fields(): void
    {
        $this->actingAsUserWithPermissions(['users.edit']);
        $user = User::factory()->create();

        $this->putJson("/api/v1/users/{$user->id}", [
            'name' => 'Same', 'email' => $user->email, 'status' => 'inactive', 'password' => 'Something-else-1',
        ])->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_update_email_must_be_unique_and_permission_is_required(): void
    {
        $this->actingAsUserWithPermissions(['users.edit']);
        $user = User::factory()->create();
        User::factory()->create(['email' => 'taken@headwayit.test']);

        $this->assertApiError($this->putJson("/api/v1/users/{$user->id}", ['name' => 'x', 'email' => 'taken@headwayit.test']), 422)
            ->assertJsonValidationErrors('email');

        $this->actingAsUserWithPermissions(['users.view']);
        $this->assertApiError($this->putJson("/api/v1/users/{$user->id}", ['name' => 'x', 'email' => $user->email]), 403);
    }

    public function test_non_super_admin_cannot_edit_or_delete_a_super_admin(): void
    {
        $this->seedRolesAndPermissions();
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->putJson("/api/v1/users/{$superAdmin->id}", ['name' => 'x', 'email' => $superAdmin->email]), 403)
            ->assertJsonPath('message', 'Only a Super Admin can manage a Super Admin account.');
        $this->assertApiError($this->deleteJson("/api/v1/users/{$superAdmin->id}"), 403);
    }

    public function test_user_without_some_permissions_cannot_manage_a_more_privileged_user(): void
    {
        $this->seedRolesAndPermissions();
        $accountant = User::factory()->withRoles('Accountant')->create();
        $this->actingAsUserWithPermissions(['users.view', 'users.edit', 'users.delete']);

        $this->assertApiError($this->putJson("/api/v1/users/{$accountant->id}", ['name' => 'x', 'email' => $accountant->email]), 403)
            ->assertJsonPath('message', 'You cannot manage a user who has permissions you do not have.');
        $this->assertApiError($this->deleteJson("/api/v1/users/{$accountant->id}"), 403);
    }

    public function test_user_can_be_soft_deleted_and_is_signed_out(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAsRole('Administrator');
        $user = User::factory()->create();
        $user->createToken('phone');
        DB::table('sessions')->insert([
            'id' => str_repeat('d', 40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp(),
        ]);

        $this->assertApiSuccess($this->deleteJson("/api/v1/users/{$user->id}"))->assertJsonPath('message', 'User deleted.');

        $this->assertSoftDeleted($user);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, AuditLog::where('event', 'soft_deleted')->where('auditable_id', $user->id)->count());
        $this->assertApiError($this->getJson("/api/v1/users/{$user->id}"), 404);
    }

    public function test_user_cannot_delete_themselves(): void
    {
        $admin = $this->actingAsSuperAdmin();

        $this->assertApiError($this->deleteJson("/api/v1/users/{$admin->id}"), 422)
            ->assertJsonPath('code', 'self_action_forbidden')
            ->assertJsonPath('message', 'You cannot delete your own account.');
        $this->assertNotSoftDeleted($admin);
    }

    public function test_super_admin_can_delete_another_super_admin(): void
    {
        $this->actingAsSuperAdmin();
        $other = User::factory()->superAdmin()->create();

        $this->deleteJson("/api/v1/users/{$other->id}")->assertOk();
        $this->assertSoftDeleted($other);
    }

    public function test_delete_requires_users_delete(): void
    {
        $this->actingAsUserWithPermissions(['users.view', 'users.edit']);
        $user = User::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/users/{$user->id}"), 403);
        $this->assertNotSoftDeleted($user);
    }
}
