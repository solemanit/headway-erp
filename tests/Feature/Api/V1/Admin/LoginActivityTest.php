<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Enums\LoginStatus;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginActivityTest extends TestCase
{
    use RefreshDatabase;

    private function activity(array $attributes): LoginActivity
    {
        $activity = LoginActivity::create(array_merge([
            'email' => 'someone@headwayit.test',
            'status' => LoginStatus::Success,
            'ip_address' => '203.0.113.10',
            'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
        ], array_diff_key($attributes, ['created_at' => true])));

        if (isset($attributes['created_at'])) {
            LoginActivity::query()->whereKey($activity->id)->toBase()->update(['created_at' => $attributes['created_at']]);
        }

        return $activity->fresh();
    }

    public function test_requires_audit_logs_view(): void
    {
        $this->assertApiError($this->getJson('/api/v1/login-activities'), 401);

        $this->actingAsRole('Accountant');
        $this->assertApiError($this->getJson('/api/v1/login-activities'), 403)->assertJsonPath('message', 'This action is unauthorized.');
    }

    public function test_lists_newest_first_with_user_and_parsed_agent(): void
    {
        $this->actingAsRole('Manager');
        $user = User::factory()->create(['name' => 'Rafiq', 'email' => 'rafiq@headwayit.test']);
        $this->activity(['email' => 'old@headwayit.test', 'created_at' => now()->subDays(2)]);
        $this->activity(['user_id' => $user->id, 'email' => 'rafiq@headwayit.test', 'status' => LoginStatus::Failed, 'reason' => 'invalid_password']);

        $response = $this->getJson('/api/v1/login-activities');

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.email', 'rafiq@headwayit.test')
            ->assertJsonPath('data.0.user', ['id' => $user->id, 'name' => 'Rafiq', 'email' => 'rafiq@headwayit.test'])
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.status_label', 'Failed')
            ->assertJsonPath('data.0.reason', 'invalid_password')
            ->assertJsonPath('data.0.reason_label', 'Incorrect password')
            ->assertJsonPath('data.0.browser', 'Safari')
            ->assertJsonPath('data.0.platform', 'macOS')
            ->assertJsonPath('data.1.email', 'old@headwayit.test')
            ->assertJsonPath('data.1.user', null);
    }

    public function test_filters_by_user_status_email_search_and_date_range(): void
    {
        $this->actingAsUserWithPermissions(['audit_logs.view']);
        $user = User::factory()->create();
        $this->activity(['user_id' => $user->id, 'email' => $user->email]);
        $this->activity(['email' => 'attacker@example.test', 'status' => LoginStatus::Failed, 'ip_address' => '198.51.100.7']);
        $this->activity(['email' => 'blocked@headwayit.test', 'status' => LoginStatus::Blocked, 'created_at' => '2026-11-15 10:00:00']);

        $this->getJson("/api/v1/login-activities?filter[user_id]={$user->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/login-activities?filter[status]=failed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'attacker@example.test');
        $this->getJson('/api/v1/login-activities?filter[email]=attacker')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/login-activities?search=198.51.100')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/login-activities?search=headwayit')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/login-activities?filter[date_from]=2026-11-01&filter[date_to]=2026-11-30')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'blocked@headwayit.test');
        $this->getJson('/api/v1/login-activities?filter[date_to]=2026-11-15')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/login-activities?filter[date_from]=2026-11-16')->assertJsonCount(2, 'data');
    }

    public function test_validates_filters(): void
    {
        $this->actingAsUserWithPermissions(['audit_logs.view']);

        $this->assertApiError($this->getJson('/api/v1/login-activities?filter[status]=hacked'), 422)->assertJsonValidationErrors('filter.status');
        $this->assertApiError($this->getJson('/api/v1/login-activities?filter[date_from]=01-11-2026'), 422)->assertJsonValidationErrors('filter.date_from');
        $this->assertApiError($this->getJson('/api/v1/login-activities?filter[date_from]=2026-11-10&filter[date_to]=2026-11-01'), 422)
            ->assertJsonValidationErrors('filter.date_to');
        $this->assertApiError($this->getJson('/api/v1/login-activities?sort=ip_address'), 400);
    }

    public function test_real_login_attempts_appear_in_the_list(): void
    {
        User::factory()->create(['email' => 'real@headwayit.test']);
        $this->postJson('/api/v1/auth/login', ['email' => 'real@headwayit.test', 'password' => 'nope', 'device_name' => 'x'])->assertStatus(422);

        $this->actingAsSuperAdmin();
        $this->getJson('/api/v1/login-activities')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.email', 'real@headwayit.test');
    }
}
