<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_name_and_phone_without_password(): void
    {
        $user = $this->actingAsUserWithPermissions([], ['email' => 'me@headwayit.test']);

        $response = $this->putJson('/api/v1/auth/profile', [
            'name' => 'Updated Name',
            'email' => 'me@headwayit.test',
            'phone' => '+880 1711-000000',
        ]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Profile updated successfully.')
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.phone', '+880 1711-000000');

        $user->refresh();
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame(1, AuditLog::where('event', 'updated')->where('auditable_id', $user->id)->count());
    }

    public function test_changing_email_requires_the_current_password(): void
    {
        $this->actingAsUserWithPermissions([], ['email' => 'me@headwayit.test']);

        $this->assertApiError($this->putJson('/api/v1/auth/profile', [
            'name' => 'Me', 'email' => 'new@headwayit.test',
        ]), 422)->assertJsonPath('errors.current_password.0', 'Enter your current password to change your email address.');

        $this->assertApiError($this->putJson('/api/v1/auth/profile', [
            'name' => 'Me', 'email' => 'new@headwayit.test', 'current_password' => 'wrong',
        ]), 422)->assertJsonPath('errors.current_password.0', 'The current password is incorrect.');

        $this->putJson('/api/v1/auth/profile', [
            'name' => 'Me', 'email' => 'New@HeadwayIT.test', 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('data.email', 'new@headwayit.test');
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'taken@headwayit.test']);
        $this->actingAsUserWithPermissions([]);

        $this->assertApiError($this->putJson('/api/v1/auth/profile', [
            'name' => 'Me', 'email' => 'TAKEN@headwayit.test', 'current_password' => 'password',
        ]), 422)->assertJsonValidationErrors('email');
    }

    public function test_profile_validation(): void
    {
        $this->actingAsUserWithPermissions([]);

        $this->assertApiError($this->putJson('/api/v1/auth/profile', [
            'name' => str_repeat('x', 151), 'email' => 'not-an-email', 'phone' => 'abc',
        ]), 422)->assertJsonValidationErrors(['name', 'email', 'phone']);
    }

    public function test_user_can_upload_an_avatar_which_replaces_the_previous_one(): void
    {
        Storage::fake('public');
        $user = $this->actingAsUserWithPermissions([]);

        $first = $this->postJson('/api/v1/auth/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300),
        ]);
        $this->assertApiSuccess($first);
        $firstPath = $user->fresh()->avatar_path;
        $this->assertStringStartsWith('avatars/', $firstPath);
        Storage::disk('public')->assertExists($firstPath);
        $this->assertSame(Storage::disk('public')->url($firstPath), $first->json('data.avatar_url'));

        $this->postJson('/api/v1/auth/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('me.webp', 200, 200),
        ])->assertOk();

        $secondPath = $user->fresh()->avatar_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertExists($secondPath);
        Storage::disk('public')->assertMissing($firstPath);
    }

    public function test_avatar_must_be_an_allowed_image_up_to_2mb(): void
    {
        Storage::fake('public');
        $this->actingAsUserWithPermissions([]);

        $this->assertApiError($this->postJson('/api/v1/auth/profile/avatar', [
            'avatar' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ]), 422)->assertJsonValidationErrors('avatar');

        $this->assertApiError($this->postJson('/api/v1/auth/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('anim.gif', 100, 100),
        ]), 422)->assertJsonValidationErrors('avatar');

        $this->assertApiError($this->postJson('/api/v1/auth/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('huge.png', 100, 100)->size(2049),
        ]), 422)->assertJsonPath('errors.avatar.0', 'The profile picture may not be larger than 2 MB.');

        $this->assertApiError($this->postJson('/api/v1/auth/profile/avatar', []), 422)->assertJsonValidationErrors('avatar');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_profile_endpoints_require_authentication(): void
    {
        $this->assertApiError($this->putJson('/api/v1/auth/profile', ['name' => 'x']), 401);
        $this->assertApiError($this->postJson('/api/v1/auth/profile/avatar'), 401);
    }
}
