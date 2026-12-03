<?php

namespace Database\Seeders;

use App\Services\Audit\AuditLogger;
use Illuminate\Database\Seeder;

/**
 * Seeds reference data and the initial Super Admin. Every seeder is
 * idempotent, so this can be re-run safely. Audit entries are suppressed
 * while seeding (model events otherwise still run, e.g. slug generation).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        AuditLogger::withoutAuditing(fn () => $this->call([
            RolesAndPermissionsSeeder::class,
            SettingsSeeder::class,
            ChartOfAccountsSeeder::class,
            ExpenseCategorySeeder::class,
            CourseCategorySeeder::class,
            DepartmentSeeder::class,
            AdminUserSeeder::class,
        ]));
    }
}
