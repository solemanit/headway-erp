<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const string GENERIC = 'If an account exists for that email address, a password reset link has been sent to it.';

    public function test_forgot_password_emails_a_link_into_the_spa(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://erp.headwayit.test/']);
        $user = User::factory()->create(['email' => 'reset@headwayit.test']);

        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'RESET@headwayit.test']);

        $this->assertApiSuccess($response)->assertJsonPath('message', self::GENERIC);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            return $url === 'https://erp.headwayit.test/reset-password?token='.$notification->token.'&email=reset%40headwayit.test';
        });
    }

    public function test_forgot_password_gives_the_same_response_for_unknown_emails(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@headwayit.test']);

        $this->assertApiSuccess($response)->assertJsonPath('message', self::GENERIC);
        Notification::assertNothingSent();
    }

    public function test_inactive_users_receive_no_reset_email(): void
    {
        Notification::fake();
        User::factory()->inactive()->create(['email' => 'inactive@headwayit.test']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'inactive@headwayit.test'])
            ->assertOk()
            ->assertJsonPath('message', self::GENERIC);

        Notification::assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_forgot_password_validates_the_email(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/forgot-password', ['email' => 'nope']), 422)
            ->assertJsonValidationErrors('email');
    }

    public function test_forgot_password_is_throttled(): void
    {
        Notification::fake();

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => "u{$i}@headwayit.test"])->assertOk();
        }

        $this->assertApiError($this->postJson('/api/v1/auth/forgot-password', ['email' => 'x@headwayit.test']), 429)
            ->assertJsonPath('message', 'Too many requests. Please slow down and try again shortly.');
    }

    public function test_reset_password_changes_password_and_signs_out_everywhere(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['email' => 'reset@headwayit.test']);
        $user->createToken('phone');
        DB::table('sessions')->insert([
            'id' => str_repeat('a', 40), 'user_id' => $user->id, 'ip_address' => '10.0.0.1',
            'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => now()->getTimestamp(),
        ]);
        $rememberToken = $user->remember_token;
        $token = Password::broker()->createToken($user);

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'reset@headwayit.test',
            'password' => 'N3w-Secure-Passw0rd',
            'password_confirmation' => 'N3w-Secure-Passw0rd',
        ]);

        $this->assertApiSuccess($response);
        $user->refresh();
        $this->assertTrue(Hash::check('N3w-Secure-Passw0rd', $user->password));
        $this->assertNotSame($rememberToken, $user->remember_token);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count(), 'The token is single-use.');
        $this->assertSame(1, AuditLog::where('event', 'auth.password_reset')->count());
    }

    public function test_reset_password_rejects_an_invalid_token(): void
    {
        User::factory()->create(['email' => 'reset@headwayit.test']);

        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'not-a-real-token',
            'email' => 'reset@headwayit.test',
            'password' => 'N3w-Secure-Passw0rd',
            'password_confirmation' => 'N3w-Secure-Passw0rd',
        ]);

        $this->assertApiError($response, 422)->assertJsonPath('errors.email.0', 'This password reset token is invalid.');
    }

    public function test_reset_password_does_not_reveal_unknown_emails(): void
    {
        $response = $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'whatever',
            'email' => 'nobody@headwayit.test',
            'password' => 'N3w-Secure-Passw0rd',
            'password_confirmation' => 'N3w-Secure-Passw0rd',
        ]);

        $this->assertApiError($response, 422)->assertJsonPath('errors.email.0', 'This password reset token is invalid.');
    }

    public function test_reset_password_is_refused_for_inactive_accounts(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'inactive@headwayit.test']);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => 'inactive@headwayit.test',
            'password' => 'N3w-Secure-Passw0rd',
            'password_confirmation' => 'N3w-Secure-Passw0rd',
        ])->assertStatus(422)->assertJsonPath('errors.email.0', 'This password reset token is invalid.');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_reset_password_validates_input(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/reset-password', [
            'email' => 'bad',
            'password' => 'short',
            'password_confirmation' => 'different',
        ]), 422)->assertJsonValidationErrors(['token', 'email', 'password']);
    }
}
