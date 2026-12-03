<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsersActionsTest extends TestCase
{
    use RefreshDatabase;

    private function insertSession(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp(),
        ]);
    }

    public function test_deactivation_revokes_tokens_and_database_sessions(): void
    {
        config(['session.driver' => 'database']);
        $this->actingAsRole('Administrator');
        $user = User::factory()->create();
        $user->createToken('phone');
        $this->insertSession($user, str_repeat('a', 40));
        $remember = $user->remember_token;

        $response = $this->postJson("/api/v1/users/{$user->id}/deactivate");

        $this->assertApiSuccess($response)->assertJsonPath('message', 'User deactivated.')->assertJsonPath('data.status', 'inactive');
        $user->refresh();
        $this->assertFalse($user->isActive());
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertNotSame($remember, $user->remember_token);

        $audit = AuditLog::where('event', 'user.deactivated')->sole();
        $this->assertSame(['status' => 'active'], $audit->old_values);
        $this->assertSame(['status' => 'inactive'], $audit->new_values);
    }

    public function test_deactivated_user_token_stops_working(): void
    {
        $admin = User::factory()->create();
        $this->seedRolesAndPermissions();
        $admin->assignRole('Administrator');
        $user = User::factory()->create();
        $token = $user->createToken('phone')->plainTextToken;

        $this->actingAs($admin, 'sanctum')->postJson("/api/v1/users/{$user->id}/deactivate")->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_activation(): void
    {
        $this->actingAsRole('Administrator');
        $user = User::factory()->inactive()->create();

        $this->assertApiSuccess($this->postJson("/api/v1/users/{$user->id}/activate"))->assertJsonPath('data.status', 'active');
        $this->assertTrue($user->fresh()->isActive());
        $this->assertSame(1, AuditLog::where('event', 'user.activated')->count());
        $this->assertSame(0, AuditLog::where('event', 'updated')->where('auditable_id', $user->id)->count());
    }

    public function test_activating_an_active_or_deactivating_an_inactive_user_is_a_conflict(): void
    {
        $this->actingAsRole('Administrator');
        $active = User::factory()->create();
        $inactive = User::factory()->inactive()->create();

        $this->assertApiError($this->postJson("/api/v1/users/{$active->id}/activate"), 409)->assertJsonPath('code', 'already_active');
        $this->assertApiError($this->postJson("/api/v1/users/{$inactive->id}/deactivate"), 409)->assertJsonPath('code', 'already_inactive');
    }

    public function test_user_cannot_deactivate_themselves(): void
    {
        $admin = $this->actingAsSuperAdmin();

        $this->assertApiError($this->postJson("/api/v1/users/{$admin->id}/deactivate"), 422)
            ->assertJsonPath('message', 'You cannot deactivate your own account.');
    }

    public function test_activate_and_deactivate_require_users_manage(): void
    {
        $this->actingAsUserWithPermissions(['users.view', 'users.edit']);
        $user = User::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/users/{$user->id}/deactivate"), 403);
        $this->assertApiError($this->postJson("/api/v1/users/{$user->id}/activate"), 403);
    }

    public function test_administrator_cannot_deactivate_a_super_admin(): void
    {
        $this->seedRolesAndPermissions();
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->postJson("/api/v1/users/{$superAdmin->id}/deactivate"), 403);
        $this->assertTrue($superAdmin->fresh()->isActive());
    }

    public function test_the_last_active_super_admin_is_protected_for_every_actor(): void
    {
        $this->seedRolesAndPermissions();
        $lastSuperAdmin = User::factory()->superAdmin()->create();
        User::factory()->superAdmin()->inactive()->create();
        $actor = User::factory()->withRoles('Administrator')->create();
        $service = app(UserService::class);

        foreach ([
            fn () => $service->deactivate($lastSuperAdmin, $actor),
            fn () => $service->delete($lastSuperAdmin, $actor),
            fn () => $service->syncRoles($lastSuperAdmin, ['Administrator'], $actor),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected the last Super Admin to be protected.');
            } catch (BusinessRuleException $e) {
                $this->assertSame('last_super_admin', $e->errorCode());
            }
        }

        $lastSuperAdmin->refresh();
        $this->assertTrue($lastSuperAdmin->isActive());
        $this->assertTrue($lastSuperAdmin->isSuperAdmin());
    }

    public function test_roles_can_be_replaced_with_audit_of_added_and_removed(): void
    {
        $this->actingAsRole('Administrator');
        $user = User::factory()->withRoles('Employee', 'Instructor')->create();

        $response = $this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => ['Accountant', 'Employee']]);

        $this->assertApiSuccess($response)->assertJsonPath('data.roles', ['Accountant', 'Employee']);
        $this->assertTrue($user->fresh()->hasExactRoles(['Accountant', 'Employee']));

        $audit = AuditLog::where('event', 'user.roles_updated')->sole();
        $this->assertSame(['roles' => ['Employee', 'Instructor']], $audit->old_values);
        $this->assertSame(['roles' => ['Accountant', 'Employee']], $audit->new_values);
        $this->assertSame(['added' => ['Accountant'], 'removed' => ['Instructor']], $audit->meta);

        $this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => []])->assertOk()->assertJsonPath('data.roles', []);
    }

    public function test_user_cannot_change_their_own_roles(): void
    {
        $admin = $this->actingAsRole('Administrator');

        $this->assertApiError($this->putJson("/api/v1/users/{$admin->id}/roles", ['roles' => ['Employee']]), 422)
            ->assertJsonPath('message', 'You cannot change your own roles.');

        $superAdmin = $this->actingAsSuperAdmin();
        $this->assertApiError($this->putJson("/api/v1/users/{$superAdmin->id}/roles", ['roles' => []]), 422);
        $this->assertTrue($superAdmin->fresh()->isSuperAdmin());
    }

    public function test_super_admin_role_rules_on_role_assignment(): void
    {
        $this->seedRolesAndPermissions();
        $target = User::factory()->withRoles('Employee')->create();
        $otherSuperAdmin = User::factory()->superAdmin()->create();

        $this->actingAsRole('Administrator');
        $this->assertApiError($this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => ['Super Admin']]), 403)
            ->assertJsonPath('message', 'Only a Super Admin can assign the Super Admin role.');
        $this->assertApiError($this->putJson("/api/v1/users/{$otherSuperAdmin->id}/roles", ['roles' => ['Employee']]), 403);

        $this->actingAsSuperAdmin();
        $this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => ['Super Admin']])->assertOk()->assertJsonPath('data.is_super_admin', true);
        $this->putJson("/api/v1/users/{$otherSuperAdmin->id}/roles", ['roles' => ['Employee']])->assertOk()->assertJsonPath('data.is_super_admin', false);
    }

    public function test_role_assignment_requires_users_manage_and_valid_roles(): void
    {
        $this->actingAsUserWithPermissions(['users.view', 'users.edit']);
        $user = User::factory()->create();
        $this->assertApiError($this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => ['Employee']]), 403);

        $this->actingAsRole('Administrator');
        $this->assertApiError($this->putJson("/api/v1/users/{$user->id}/roles", []), 422)->assertJsonValidationErrors('roles');
        $this->assertApiError($this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => ['Ghost', 'Employee', 'Employee']]), 422)
            ->assertJsonValidationErrors(['roles.0', 'roles.1']);
    }

    public function test_admin_can_reset_another_users_password(): void
    {
        $this->actingAsRole('Administrator');
        $user = User::factory()->create();
        $user->createToken('phone');

        $response = $this->postJson("/api/v1/users/{$user->id}/reset-password", ['password' => 'Admin-Set-Passw0rd']);

        $this->assertApiSuccess($response);
        $this->assertTrue(Hash::check('Admin-Set-Passw0rd', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());

        $audit = AuditLog::where('event', 'user.password_reset')->sole();
        $this->assertSame(['via' => 'administrator'], $audit->meta);
        $this->assertNull($audit->new_values);
    }

    public function test_admin_reset_password_rules(): void
    {
        $this->seedRolesAndPermissions();
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = $this->actingAsRole('Administrator');

        $this->assertApiError($this->postJson("/api/v1/users/{$admin->id}/reset-password", ['password' => 'Admin-Set-Passw0rd']), 422)
            ->assertJsonPath('code', 'self_action_forbidden');
        $this->assertApiError($this->postJson("/api/v1/users/{$superAdmin->id}/reset-password", ['password' => 'Admin-Set-Passw0rd']), 403);
        $this->assertApiError($this->postJson("/api/v1/users/{$superAdmin->id}/reset-password", ['password' => 'short']), 422)
            ->assertJsonValidationErrors('password');

        $this->actingAsUserWithPermissions(['users.edit']);
        $user = User::factory()->create();
        $this->assertApiError($this->postJson("/api/v1/users/{$user->id}/reset-password", ['password' => 'Admin-Set-Passw0rd']), 403);
    }

    public function test_actions_on_missing_users_return_404(): void
    {
        $this->actingAsSuperAdmin();

        $this->assertApiError($this->postJson('/api/v1/users/999999/deactivate'), 404);
        $this->assertApiError($this->putJson('/api/v1/users/999999/roles', ['roles' => []]), 404);
    }
}
