<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\CourseCategorySeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\ExpenseCategorySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    private bool $rolesSeeded = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rolesSeeded = false;
    }

    /** Seeds the permission matrix and default roles (once per test). */
    protected function seedRolesAndPermissions(): void
    {
        if ($this->rolesSeeded) {
            return;
        }

        $this->seed(RolesAndPermissionsSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->rolesSeeded = true;
    }

    /** @param  array<string, mixed>  $attributes */
    protected function actingAsRole(string $role, array $attributes = []): User
    {
        $this->seedRolesAndPermissions();

        $user = User::factory()->create($attributes);
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    /** @param  array<string, mixed>  $attributes */
    protected function actingAsSuperAdmin(array $attributes = []): User
    {
        return $this->actingAsRole(User::SUPER_ADMIN_ROLE, $attributes);
    }

    /**
     * @param  list<string>  $permissions  e.g. ['courses.view', 'courses.create']
     * @param  array<string, mixed>  $attributes
     */
    protected function actingAsUserWithPermissions(array $permissions, array $attributes = []): User
    {
        $this->seedRolesAndPermissions();

        $user = User::factory()->create($attributes);
        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }
        Sanctum::actingAs($user);

        return $user;
    }

    protected function seedChartOfAccounts(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
    }

    /** Chart of accounts, expense categories, course categories, departments & designations. */
    protected function seedReferenceData(): void
    {
        $this->seed([
            ChartOfAccountsSeeder::class,
            ExpenseCategorySeeder::class,
            CourseCategorySeeder::class,
            DepartmentSeeder::class,
        ]);
    }

    protected function assertApiSuccess(TestResponse $response, int $status = 200): TestResponse
    {
        $response->assertStatus($status)->assertJsonPath('success', true);

        return $response;
    }

    protected function assertApiError(TestResponse $response, int $status): TestResponse
    {
        $response->assertStatus($status)->assertJsonPath('success', false);

        return $response;
    }
}
