<?php

namespace Tests\Unit\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_seed_creates_reference_data_and_the_super_admin_without_audit_noise(): void
    {
        config(['app.admin' => ['name' => 'System Administrator', 'email' => 'admin@headwayit.local', 'password' => 'Seeded-Passw0rd!']]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(216, Permission::count());
        $admin = User::where('email', 'admin@headwayit.local')->sole();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue(Hash::check('Seeded-Passw0rd!', $admin->password));
        $this->assertSame(0, AuditLog::count(), 'Seeding is not audited.');

        // Idempotent: a second run neither duplicates nor resets anything.
        config(['app.admin.password' => 'Other-Passw0rd!']);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertSame(216, Permission::count());
        $this->assertTrue(Hash::check('Seeded-Passw0rd!', User::sole()->password));
    }
}
