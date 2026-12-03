<?php

namespace Tests\Unit\Services;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Notifications\RecipientResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class RecipientResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolves_direct_role_and_super_admin_holders_who_are_active(): void
    {
        $this->seedRolesAndPermissions();

        $direct = $this->user('Direct Holder', fn (User $user) => $user->givePermissionTo('expenses.approve'));
        $manager = $this->user('Manager Role', fn (User $user) => $user->assignRole('Manager'));
        $superAdmin = $this->user('Super Admin', fn (User $user) => $user->assignRole(User::SUPER_ADMIN_ROLE));
        $this->user('Accountant Role', fn (User $user) => $user->assignRole('Accountant'));
        $this->user('No Permissions');
        $this->user('Inactive Holder', fn (User $user) => $user->givePermissionTo('expenses.approve'), ['status' => UserStatus::Inactive]);
        $this->user('Deleted Manager', fn (User $user) => $user->assignRole('Manager'))->delete();

        $recipients = app(RecipientResolver::class)->usersWithPermission('expenses.approve');

        $this->assertEqualsCanonicalizing(
            [$direct->id, $manager->id, $superAdmin->id],
            $recipients->pluck('id')->all(),
        );
        $this->assertSame(['Direct Holder', 'Manager Role', 'Super Admin'], $recipients->pluck('name')->all());
    }

    public function test_super_admins_receive_everything_even_without_the_permission_row(): void
    {
        $this->seedRolesAndPermissions();
        $superAdmin = $this->user('Super Admin', fn (User $user) => $user->assignRole(User::SUPER_ADMIN_ROLE));
        $superAdmin->roles()->first()->permissions()->detach();

        $recipients = app(RecipientResolver::class)->usersWithPermission('invoices.view');

        $this->assertSame([$superAdmin->id], $recipients->pluck('id')->all());
    }

    public function test_unseeded_permission_resolves_to_nobody(): void
    {
        $this->user('Someone');

        $this->assertTrue(app(RecipientResolver::class)->usersWithPermission('enrollments.approve')->isEmpty());
    }

    public function test_unknown_permission_names_are_programming_errors(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown permission [expenses.aprove].');

        app(RecipientResolver::class)->usersWithPermission('expenses.aprove');
    }

    /** @param  array<string, mixed>  $attributes */
    private function user(string $name, ?callable $setup = null, array $attributes = []): User
    {
        $user = User::factory()->create(['name' => $name] + $attributes);
        if ($setup !== null) {
            $setup($user);
        }

        return $user;
    }
}
