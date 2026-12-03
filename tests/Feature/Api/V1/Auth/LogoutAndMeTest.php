<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\LoginStatus;
use App\Models\Employee;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LogoutAndMeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost']]);
    }

    public function test_me_requires_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/auth/me'), 401)->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_me_returns_profile_roles_and_permissions(): void
    {
        $user = $this->actingAsRole('Instructor', ['name' => 'Nusrat Jahan', 'phone' => '01711000000']);
        $user->givePermissionTo('reports.view');

        $response = $this->getJson('/api/v1/auth/me');

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Nusrat Jahan')
            ->assertJsonPath('data.phone', '01711000000')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.status_label', 'Active')
            ->assertJsonPath('data.roles', ['Instructor'])
            ->assertJsonPath('data.is_super_admin', false)
            ->assertJsonPath('data.avatar_url', null)
            ->assertJsonPath('data.employee_id', null)
            ->assertJsonStructure(['data' => [
                'id', 'name', 'email', 'phone', 'avatar_url', 'status', 'roles', 'permissions',
                'is_super_admin', 'employee_id', 'last_login_at',
            ]]);

        $permissions = $response->json('data.permissions');
        $this->assertContains('attendance.create', $permissions, 'Role permission');
        $this->assertContains('reports.view', $permissions, 'Direct permission');
        $this->assertNotContains('invoices.view', $permissions);
        $this->assertSame($permissions, collect($permissions)->sort()->values()->all(), 'Permissions are sorted.');
    }

    public function test_me_lists_every_permission_for_a_super_admin(): void
    {
        $this->actingAsSuperAdmin();

        $response = $this->getJson('/api/v1/auth/me')->assertOk();

        $response->assertJsonPath('data.is_super_admin', true)->assertJsonPath('data.roles', ['Super Admin']);
        $this->assertCount(Permission::count(), $response->json('data.permissions'));
        $this->assertCount(27 * 8, $response->json('data.permissions'));
    }

    public function test_me_includes_the_linked_employee_id(): void
    {
        $user = $this->actingAsRole('Employee');
        $employee = Employee::create(['employee_code' => 'EMP-0001', 'name' => $user->name, 'user_id' => $user->id]);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.employee_id', $employee->id);
    }

    public function test_deactivated_user_is_rejected_by_the_active_middleware(): void
    {
        $this->actingAsRole('Employee', ['status' => 'inactive']);

        $this->assertApiError($this->getJson('/api/v1/auth/me'), 403)->assertJsonPath('code', 'account_inactive');
    }

    public function test_token_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $current = $user->createToken('phone')->plainTextToken;
        $other = $user->createToken('laptop')->plainTextToken;

        $response = $this->withToken($current)->postJson('/api/v1/auth/logout');

        $this->assertApiSuccess($response)->assertJsonPath('message', 'Signed out successfully.');
        $this->assertNull(PersonalAccessToken::findToken($current));
        $this->assertNotNull(PersonalAccessToken::findToken($other));

        $activity = LoginActivity::sole();
        $this->assertSame(LoginStatus::Logout, $activity->status);
        $this->assertSame($user->id, $activity->user_id);

        $this->app['auth']->forgetGuards();
        $this->withToken($current)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_spa_logout_ends_the_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web');

        $response = $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'])
            ->postJson('/api/v1/auth/logout');

        $this->assertApiSuccess($response);
        $this->assertGuest('web');
        $this->assertSame(LoginStatus::Logout, LoginActivity::sole()->status);
    }

    public function test_spa_login_then_logout_flow(): void
    {
        $this->seedRolesAndPermissions();
        User::factory()->create(['email' => 'flow@headwayit.test']);
        $spa = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

        $this->withHeaders($spa)->postJson('/api/v1/auth/login', ['email' => 'flow@headwayit.test', 'password' => 'password'])->assertOk();
        $this->withHeaders($spa)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', 'flow@headwayit.test');
        $this->withHeaders($spa)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertGuest('web');
        $this->assertSame(
            [LoginStatus::Success, LoginStatus::Logout],
            LoginActivity::orderBy('id')->get()->pluck('status')->all(),
        );
    }

    public function test_logout_requires_authentication(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/logout'), 401);
    }
}
