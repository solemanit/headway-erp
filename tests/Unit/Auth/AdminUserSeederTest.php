<?php

namespace Tests\Unit\Auth;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_the_super_admin_from_configuration(): void
    {
        config(['app.admin' => ['name' => 'Root Admin', 'email' => 'Root@HeadwayIT.local', 'password' => 'Configured-Passw0rd!']]);
        $this->seedRolesAndPermissions();

        $this->seed(AdminUserSeeder::class);

        $admin = User::where('email', 'root@headwayit.local')->sole();
        $this->assertSame('Root Admin', $admin->name);
        $this->assertTrue($admin->isActive());
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('Configured-Passw0rd!', $admin->password));
    }

    public function test_generates_and_prints_a_password_when_none_is_configured(): void
    {
        config(['app.admin' => ['name' => 'Root Admin', 'email' => 'root@headwayit.local', 'password' => null]]);

        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsOutputToContain('generated password for root@headwayit.local')
            ->assertSuccessful();

        $admin = User::where('email', 'root@headwayit.local')->sole();
        $this->assertTrue($admin->isSuperAdmin(), 'The role is created when missing.');
        $this->assertNotEmpty($admin->password);
        $this->assertFalse(Hash::check('', $admin->password));
    }

    public function test_re_running_never_overwrites_the_existing_password(): void
    {
        config(['app.admin' => ['name' => 'Root Admin', 'email' => 'root@headwayit.local', 'password' => 'First-Passw0rd!']]);
        $this->seedRolesAndPermissions();
        $this->seed(AdminUserSeeder::class);

        config(['app.admin.password' => 'Second-Passw0rd!']);
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsOutputToContain('already exists')
            ->doesntExpectOutputToContain('generated password')
            ->assertSuccessful();

        $this->assertSame(1, User::count());
        $this->assertTrue(Hash::check('First-Passw0rd!', User::sole()->password));
    }

    public function test_existing_account_without_the_role_is_promoted(): void
    {
        $this->seedRolesAndPermissions();
        $existing = User::factory()->create(['email' => 'root@headwayit.local']);
        config(['app.admin' => ['name' => 'Root Admin', 'email' => 'root@headwayit.local', 'password' => 'Ignored-Passw0rd!']]);

        $this->seed(AdminUserSeeder::class);

        $existing->refresh();
        $this->assertTrue($existing->isSuperAdmin());
        $this->assertTrue(Hash::check('password', $existing->password));
    }

    public function test_invalid_email_creates_nothing(): void
    {
        config(['app.admin' => ['name' => 'Root', 'email' => 'not-an-email', 'password' => 'X-Passw0rd!']]);

        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class])
            ->expectsOutputToContain('ADMIN_EMAIL is missing or invalid')
            ->assertSuccessful();

        $this->assertSame(0, User::count());
    }
}
