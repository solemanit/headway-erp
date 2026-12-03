<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'current_password' => 'password',
            'password' => 'Br4nd-New-Passw0rd',
            'password_confirmation' => 'Br4nd-New-Passw0rd',
        ], $overrides);
    }

    public function test_user_can_change_password_and_other_tokens_are_revoked(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $current = $user->createToken('current')->plainTextToken;
        $other = $user->createToken('other')->plainTextToken;
        DB::table('sessions')->insert([
            'id' => str_repeat('b', 40), 'user_id' => $user->id, 'ip_address' => '10.0.0.2',
            'user_agent' => 'Safari', 'payload' => '', 'last_activity' => now()->getTimestamp(),
        ]);

        $response = $this->withToken($current)->putJson('/api/v1/auth/password', $this->payload());

        $this->assertApiSuccess($response);
        $this->assertTrue(Hash::check('Br4nd-New-Passw0rd', $user->fresh()->password));
        $this->assertNotNull(PersonalAccessToken::findToken($current), 'The current token stays valid.');
        $this->assertNull(PersonalAccessToken::findToken($other));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());

        $audit = AuditLog::where('event', 'auth.password_changed')->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame(0, AuditLog::where('event', 'updated')->count(), 'The password hash is never audited as a field change.');
    }

    public function test_current_password_must_be_correct(): void
    {
        $user = $this->actingAsUserWithPermissions([]);

        $response = $this->putJson('/api/v1/auth/password', $this->payload(['current_password' => 'wrong']));

        $this->assertApiError($response, 422)->assertJsonPath('errors.current_password.0', 'The current password is incorrect.');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_new_password_must_be_confirmed_and_different(): void
    {
        $this->actingAsUserWithPermissions([]);

        $this->assertApiError($this->putJson('/api/v1/auth/password', $this->payload(['password_confirmation' => 'nope'])), 422)
            ->assertJsonValidationErrors('password');

        $this->assertApiError($this->putJson('/api/v1/auth/password', $this->payload([
            'password' => 'password',
            'password_confirmation' => 'password',
        ])), 422)->assertJsonPath('errors.password.0', 'The new password must be different from the current password.');
    }

    public function test_requires_authentication(): void
    {
        $this->assertApiError($this->putJson('/api/v1/auth/password', $this->payload()), 401);
    }
}
