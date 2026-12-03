<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\LoginStatus;
use App\Models\AuditLog;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/auth/login';

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost']]);
        $this->seedRolesAndPermissions();
    }

    /** A request from the first-party SPA (Sanctum starts a session for it). */
    private function spaLogin(array $payload): TestResponse
    {
        return $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/login'])
            ->postJson(self::URL, $payload);
    }

    public function test_spa_login_starts_an_authenticated_session(): void
    {
        $user = User::factory()->withRoles('Accountant')->create(['email' => 'rahim@headwayit.test']);

        $response = $this->spaLogin(['email' => 'rahim@headwayit.test', 'password' => 'password']);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Signed in successfully.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', 'rahim@headwayit.test')
            ->assertJsonPath('data.user.roles', ['Accountant'])
            ->assertJsonPath('data.user.is_super_admin', false)
            ->assertJsonMissingPath('data.token');

        $this->assertContains('invoices.view', $response->json('data.user.permissions'));
        $this->assertNotContains('users.manage', $response->json('data.user.permissions'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_token_login_issues_a_personal_access_token(): void
    {
        $user = User::factory()->create(['email' => 'karim@headwayit.test']);

        $response = $this->postJson(self::URL, [
            'email' => 'karim@headwayit.test',
            'password' => 'password',
            'device_name' => 'Postman',
        ]);

        $this->assertApiSuccess($response)->assertJsonPath('data.user.id', $user->id);

        $token = $response->json('data.token');
        $this->assertIsString($token);
        $this->assertNotNull(PersonalAccessToken::findToken($token));
        $this->assertSame('Postman', $user->tokens()->sole()->name);
        $this->assertNotNull($user->tokens()->sole()->expires_at, 'Tokens expire per sanctum.expiration.');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_successful_login_records_activity_audit_and_last_login(): void
    {
        $user = User::factory()->create(['email' => 'audit@headwayit.test']);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0 Safari/537.36')
            ->postJson(self::URL, ['email' => 'audit@headwayit.test', 'password' => 'password', 'device_name' => 'cli'])
            ->assertOk();

        $user->refresh();
        $this->assertNotNull($user->last_login_at);
        $this->assertSame('127.0.0.1', $user->last_login_ip);

        $activity = LoginActivity::sole();
        $this->assertSame(LoginStatus::Success, $activity->status);
        $this->assertSame($user->id, $activity->user_id);
        $this->assertSame('audit@headwayit.test', $activity->email);
        $this->assertSame('127.0.0.1', $activity->ip_address);
        $this->assertStringContainsString('Chrome', (string) $activity->user_agent);
        $this->assertNull($activity->reason);

        $audit = AuditLog::where('event', 'auth.login')->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame(['method' => 'token', 'device_name' => 'cli'], $audit->meta);
    }

    public function test_email_is_matched_case_insensitively(): void
    {
        User::factory()->create(['email' => 'Mixed.Case@HeadwayIT.test']);

        $this->postJson(self::URL, ['email' => '  MIXED.case@headwayit.TEST ', 'password' => 'password', 'device_name' => 'x'])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'mixed.case@headwayit.test');
    }

    public function test_wrong_password_returns_generic_error_and_is_recorded(): void
    {
        $user = User::factory()->create(['email' => 'user@headwayit.test']);

        $response = $this->postJson(self::URL, ['email' => 'user@headwayit.test', 'password' => 'wrong-password', 'device_name' => 'x']);

        $this->assertApiError($response, 422)
            ->assertJsonPath('message', 'These credentials do not match our records.')
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $activity = LoginActivity::sole();
        $this->assertSame(LoginStatus::Failed, $activity->status);
        $this->assertSame($user->id, $activity->user_id);
        $this->assertSame('invalid_password', $activity->reason);
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_unknown_email_returns_the_same_generic_error(): void
    {
        $response = $this->postJson(self::URL, ['email' => 'nobody@headwayit.test', 'password' => 'password', 'device_name' => 'x']);

        $this->assertApiError($response, 422)
            ->assertJsonPath('message', 'These credentials do not match our records.')
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $activity = LoginActivity::sole();
        $this->assertSame(LoginStatus::Failed, $activity->status);
        $this->assertNull($activity->user_id);
        $this->assertSame('nobody@headwayit.test', $activity->email);
        $this->assertSame('unknown_email', $activity->reason);
    }

    public function test_inactive_user_with_valid_password_is_blocked_with_account_inactive_code(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'inactive@headwayit.test']);

        $response = $this->spaLogin(['email' => 'inactive@headwayit.test', 'password' => 'password']);

        $this->assertApiError($response, 403)->assertJsonPath('code', 'account_inactive');
        $this->assertGuest('web');

        $activity = LoginActivity::sole();
        $this->assertSame(LoginStatus::Blocked, $activity->status);
        $this->assertSame('account_inactive', $activity->reason);
        $this->assertSame($user->id, $activity->user_id);
    }

    public function test_inactive_user_in_token_mode_gets_no_token(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'inactive@headwayit.test']);

        $this->postJson(self::URL, ['email' => 'inactive@headwayit.test', 'password' => 'password', 'device_name' => 'x'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'account_inactive');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_inactive_user_with_wrong_password_gets_the_generic_error(): void
    {
        User::factory()->inactive()->create(['email' => 'inactive@headwayit.test']);

        $this->postJson(self::URL, ['email' => 'inactive@headwayit.test', 'password' => 'not-it', 'device_name' => 'x'])
            ->assertStatus(422)
            ->assertJsonMissingPath('code')
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
    }

    public function test_soft_deleted_user_cannot_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'gone@headwayit.test']);
        $user->delete();

        $this->postJson(self::URL, ['email' => 'gone@headwayit.test', 'password' => 'password', 'device_name' => 'x'])
            ->assertStatus(422);
    }

    public function test_cookie_login_without_a_session_is_rejected(): void
    {
        User::factory()->create(['email' => 'user@headwayit.test']);

        $response = $this->postJson(self::URL, ['email' => 'user@headwayit.test', 'password' => 'password']);

        $this->assertApiError($response, 422)
            ->assertJsonPath('code', 'session_required')
            ->assertJsonValidationErrors('device_name');
        $this->assertSame(0, LoginActivity::count());
    }

    public function test_validation_errors_use_the_error_envelope(): void
    {
        $response = $this->postJson(self::URL, ['email' => 'not-an-email', 'device_name' => str_repeat('x', 101)]);

        $this->assertApiError($response, 422)->assertJsonValidationErrors(['email', 'password', 'device_name']);
    }

    public function test_login_is_rate_limited_per_email_and_ip_and_blocked_attempts_are_recorded(): void
    {
        User::factory()->create(['email' => 'target@headwayit.test']);
        $payload = ['email' => 'target@headwayit.test', 'password' => 'wrong', 'device_name' => 'x'];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::URL, $payload)->assertStatus(422);
        }

        $response = $this->postJson(self::URL, ['email' => 'TARGET@headwayit.test'] + $payload);

        $this->assertApiError($response, 429)->assertJsonPath('code', 'too_many_attempts');
        $this->assertStringStartsWith('Too many login attempts.', $response->json('message'));
        $response->assertHeader('Retry-After');

        $this->assertSame(1, LoginActivity::query()->where('status', LoginStatus::Blocked->value)->where('reason', 'too_many_attempts')->count());

        // A different email from the same IP is not affected.
        $this->postJson(self::URL, ['email' => 'other@headwayit.test'] + $payload)->assertStatus(422);
    }

    public function test_remember_me_sets_the_recaller_cookie(): void
    {
        User::factory()->create(['email' => 'remember@headwayit.test']);

        $response = $this->spaLogin(['email' => 'remember@headwayit.test', 'password' => 'password', 'remember' => true]);

        $response->assertOk();
        $this->assertNotEmpty(array_filter(
            $response->headers->getCookies(),
            fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'),
        ));
    }
}
