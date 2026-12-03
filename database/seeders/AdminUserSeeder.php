<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the initial Super Admin from config('app.admin') (ADMIN_NAME,
 * ADMIN_EMAIL, ADMIN_PASSWORD). Idempotent: an existing account is never
 * given a new password; it only gets the Super Admin role if it lacks it.
 * When ADMIN_PASSWORD is empty a random password is generated and printed once.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $name = trim((string) config('app.admin.name')) ?: 'System Administrator';
        $email = User::normalizeEmail((string) config('app.admin.email'));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->command?->error('AdminUserSeeder: ADMIN_EMAIL is missing or invalid; no administrator was created.');

            return;
        }

        $role = Role::findOrCreate(User::SUPER_ADMIN_ROLE, (string) config('permissions.guard', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $existing = User::withTrashed()->where('email', $email)->first();

        if ($existing !== null) {
            if (! $existing->hasRole($role)) {
                $existing->assignRole($role);
            }

            $this->command?->info("AdminUserSeeder: {$email} already exists; its password was left unchanged.");

            if ($existing->trashed() || ! $existing->isActive()) {
                $this->command?->warn("AdminUserSeeder: {$email} is deleted or inactive. Restore/activate it manually if it should be used.");
            }

            return;
        }

        $configuredPassword = (string) config('app.admin.password');
        $password = $configuredPassword !== '' ? $configuredPassword : Str::password(20);

        DB::transaction(function () use ($name, $email, $password, $role): void {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]);
            $user->assignRole($role);
        });

        $this->command?->info("AdminUserSeeder: Super Admin {$email} created.");

        if ($configuredPassword === '') {
            $this->command?->warn("AdminUserSeeder: generated password for {$email}: {$password}");
            $this->command?->warn('Store it securely now and change it after the first sign in — it will not be shown again.');
        }
    }
}
