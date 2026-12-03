<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use App\Services\Auth\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class SessionsAndTokensTest extends TestCase
{
    use RefreshDatabase;

    private const string CURRENT = 'currentsessionid0000000000000000000000ab';

    private const string OTHER = 'othersessionid000000000000000000000000cd';

    private const string CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private const string SAFARI_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database', 'sanctum.stateful' => ['localhost']]);
        $this->user = User::factory()->create();
    }

    private function insertSession(string $id, ?int $userId, string $agent, int $minutesAgo = 0, string $ip = '10.0.0.5'): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => $ip,
            'user_agent' => $agent,
            'payload' => '',
            'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
        ]);
    }

    /** Authenticated SPA request carrying the CURRENT session cookie. */
    private function spa(): static
    {
        $this->actingAs($this->user, 'web');

        return $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/profile'])
            ->withCredentials()
            ->withCookie(config('session.cookie'), self::CURRENT);
    }

    private function identifier(string $sessionId): string
    {
        return app(SessionService::class)->publicIdentifier($sessionId);
    }

    public function test_lists_the_users_sessions_without_exposing_session_ids(): void
    {
        $this->insertSession(self::CURRENT, $this->user->id, self::CHROME_WINDOWS, 0, '127.0.0.1');
        $this->insertSession(self::OTHER, $this->user->id, self::SAFARI_IPHONE, 30);
        $this->insertSession(str_repeat('e', 40), $this->user->id, self::SAFARI_IPHONE, 60 * 24 * 3); // expired
        $this->insertSession(str_repeat('f', 40), User::factory()->create()->id, self::CHROME_WINDOWS); // someone else

        $response = $this->spa()->getJson('/api/v1/auth/sessions');

        $this->assertApiSuccess($response)->assertJsonCount(2, 'data')->assertJsonPath('meta.supported', true);

        $current = $response->json('data.0');
        $this->assertSame($this->identifier(self::CURRENT), $current['id']);
        $this->assertTrue($current['is_current']);
        $this->assertSame('Chrome', $current['browser']);
        $this->assertSame('Windows', $current['platform']);
        $this->assertSame('desktop', $current['device']);

        $other = $response->json('data.1');
        $this->assertFalse($other['is_current']);
        $this->assertSame('Safari', $other['browser']);
        $this->assertSame('iOS', $other['platform']);
        $this->assertSame('mobile', $other['device']);
        $this->assertSame('10.0.0.5', $other['ip_address']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $other['last_activity']);

        $this->assertStringNotContainsString(self::OTHER, $response->getContent());
    }

    public function test_session_listing_is_empty_when_sessions_are_not_stored_in_the_database(): void
    {
        config(['session.driver' => 'array']);
        $this->insertSession(self::OTHER, $this->user->id, self::CHROME_WINDOWS);
        $this->actingAs($this->user, 'sanctum');

        $this->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.supported', false);
    }

    public function test_user_can_end_another_session(): void
    {
        $this->insertSession(self::CURRENT, $this->user->id, self::CHROME_WINDOWS);
        $this->insertSession(self::OTHER, $this->user->id, self::SAFARI_IPHONE);

        $this->assertApiSuccess($this->spa()->deleteJson('/api/v1/auth/sessions/'.$this->identifier(self::OTHER)));

        $this->assertDatabaseMissing('sessions', ['id' => self::OTHER]);
    }

    public function test_user_cannot_end_the_current_session_here(): void
    {
        $this->insertSession(self::CURRENT, $this->user->id, self::CHROME_WINDOWS);

        $this->assertApiError($this->spa()->deleteJson('/api/v1/auth/sessions/'.$this->identifier(self::CURRENT)), 422)
            ->assertJsonPath('code', 'current_session');
    }

    public function test_user_cannot_end_another_users_session(): void
    {
        $stranger = User::factory()->create();
        $this->insertSession(self::OTHER, $stranger->id, self::CHROME_WINDOWS);
        $this->actingAs($this->user, 'sanctum');

        $this->assertApiError($this->deleteJson('/api/v1/auth/sessions/'.$this->identifier(self::OTHER)), 404)
            ->assertJsonPath('message', 'Resource not found.');
        $this->assertDatabaseHas('sessions', ['id' => self::OTHER]);
    }

    public function test_logout_others_keeps_only_the_current_session_and_token(): void
    {
        $this->insertSession(self::CURRENT, $this->user->id, self::CHROME_WINDOWS);
        $this->insertSession(self::OTHER, $this->user->id, self::SAFARI_IPHONE);
        $this->user->createToken('cli');
        $rememberToken = $this->user->fresh()->remember_token;

        $response = $this->spa()->postJson('/api/v1/auth/sessions/logout-others', ['current_password' => 'password']);

        $this->assertApiSuccess($response)->assertJsonPath('message', 'All other sessions have been signed out.');
        $this->assertDatabaseMissing('sessions', ['id' => self::OTHER]);
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertNotSame($rememberToken, $this->user->fresh()->remember_token);
    }

    public function test_logout_others_with_a_token_keeps_that_token(): void
    {
        $current = $this->user->createToken('current')->plainTextToken;
        $other = $this->user->createToken('other')->plainTextToken;
        $this->insertSession(self::OTHER, $this->user->id, self::SAFARI_IPHONE);

        $this->withToken($current)->postJson('/api/v1/auth/sessions/logout-others', ['current_password' => 'password'])->assertOk();

        $this->assertNotNull(PersonalAccessToken::findToken($current));
        $this->assertNull(PersonalAccessToken::findToken($other));
        $this->assertDatabaseMissing('sessions', ['id' => self::OTHER]);
    }

    public function test_logout_others_requires_the_current_password(): void
    {
        $this->insertSession(self::OTHER, $this->user->id, self::SAFARI_IPHONE);
        $this->actingAs($this->user, 'sanctum');

        $this->assertApiError($this->postJson('/api/v1/auth/sessions/logout-others', []), 422)->assertJsonValidationErrors('current_password');
        $this->assertApiError($this->postJson('/api/v1/auth/sessions/logout-others', ['current_password' => 'wrong']), 422)
            ->assertJsonPath('errors.current_password.0', 'The current password is incorrect.');
        $this->assertDatabaseHas('sessions', ['id' => self::OTHER]);
    }

    public function test_lists_the_users_tokens_and_marks_the_current_one(): void
    {
        $current = $this->user->createToken('current')->plainTextToken;
        $this->user->createToken('laptop');
        User::factory()->create()->createToken('someone else');

        $response = $this->withToken($current)->getJson('/api/v1/auth/tokens');

        $this->assertApiSuccess($response)->assertJsonCount(2, 'data');
        $tokens = collect($response->json('data'))->keyBy('name');
        $this->assertTrue($tokens['current']['is_current']);
        $this->assertFalse($tokens['laptop']['is_current']);
        $this->assertSame(['*'], $tokens['laptop']['abilities']);
        $this->assertArrayNotHasKey('token', $tokens['laptop']);
    }

    public function test_user_can_revoke_own_token_but_not_others(): void
    {
        $this->actingAs($this->user, 'sanctum');
        $mine = $this->user->createToken('mine')->accessToken;
        $theirs = User::factory()->create()->createToken('theirs')->accessToken;

        $this->assertApiSuccess($this->deleteJson("/api/v1/auth/tokens/{$mine->id}"))
            ->assertJsonPath('message', 'The access token has been revoked.');
        $this->assertModelMissing($mine);

        $this->assertApiError($this->deleteJson("/api/v1/auth/tokens/{$theirs->id}"), 404);
        $this->assertModelExists($theirs);
    }

    public function test_session_and_token_endpoints_require_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/auth/sessions'), 401);
        $this->assertApiError($this->postJson('/api/v1/auth/sessions/logout-others'), 401);
        $this->assertApiError($this->getJson('/api/v1/auth/tokens'), 401);
        $this->assertApiError($this->deleteJson('/api/v1/auth/tokens/1'), 401);
    }
}
