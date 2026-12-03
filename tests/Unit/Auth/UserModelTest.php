<?php

namespace Tests\Unit\Auth;

use App\Enums\LoginStatus;
use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_is_trimmed_and_lower_cased(): void
    {
        $user = User::factory()->create(['email' => '  Someone@HeadwayIT.Test ']);

        $this->assertSame('someone@headwayit.test', $user->email);
        $this->assertSame('someone@headwayit.test', User::normalizeEmail(' SOMEONE@headwayit.test'));
    }

    public function test_avatar_url_points_to_the_public_disk(): void
    {
        Storage::fake('public');

        $this->assertNull(User::factory()->make()->avatar_url);
        $this->assertSame(
            Storage::disk('public')->url('avatars/abc.jpg'),
            User::factory()->withAvatar('avatars/abc.jpg')->make()->avatar_url,
        );
    }

    public function test_status_helpers_and_scopes(): void
    {
        $active = User::factory()->create(['name' => 'Active Person', 'phone' => '01700000001']);
        $inactive = User::factory()->inactive()->create(['name' => 'Dormant Person']);
        $trashed = User::factory()->create();
        $trashed->delete();

        $this->assertTrue($active->isActive());
        $this->assertFalse($inactive->isActive());
        $this->assertFalse($trashed->fresh()->isActive(), 'Soft-deleted users are never active.');
        $this->assertSame(UserStatus::Inactive, $inactive->status);

        $this->assertSame([$active->id], User::active()->pluck('id')->all());
        $this->assertSame([$inactive->id], User::inactive()->pluck('id')->all());
        $this->assertSame([$active->id], User::search('active per')->pluck('id')->all());
        $this->assertSame([$active->id], User::search('0170000000')->pluck('id')->all());
        $this->assertCount(2, User::search('  ')->get());
    }

    public function test_effective_permissions_and_super_admin_helpers(): void
    {
        $this->seedRolesAndPermissions();
        $superAdmin = User::factory()->superAdmin()->create();
        $employee = User::factory()->withRoles('Employee')->create();
        $employee->givePermissionTo('reports.view');

        $this->assertTrue($superAdmin->isSuperAdmin());
        $this->assertCount(216, $superAdmin->effectivePermissionNames());
        $this->assertSame(
            ['attendance.view', 'courses.view', 'dashboard.view', 'notifications.view', 'reports.view'],
            $employee->effectivePermissionNames(),
        );

        $this->assertTrue($employee->holdsAllPermissions(['courses.view', 'reports.view']));
        $this->assertTrue($employee->holdsAllPermissions([]));
        $this->assertFalse($employee->holdsAllPermissions(['courses.view', 'courses.edit']));
        $this->assertTrue($superAdmin->holdsAllPermissions(['anything.at_all']));

        $this->assertSame([$superAdmin->id], User::superAdmins()->pluck('id')->all());
        $this->assertSame([$superAdmin->id], User::query()->superAdmins()->active()->pluck('id')->all());
    }

    public function test_mass_assignment_of_unknown_attributes_is_rejected_outside_production(): void
    {
        $this->expectException(MassAssignmentException::class);

        User::factory()->make()->fill(['is_admin' => true]);
    }

    public function test_login_activities_relation_and_immutability(): void
    {
        $user = User::factory()->create();
        $older = LoginActivity::create(['user_id' => $user->id, 'email' => $user->email, 'status' => LoginStatus::Success]);
        LoginActivity::query()->whereKey($older->id)->toBase()->update(['created_at' => now()->subDay()]);
        $newer = LoginActivity::create(['user_id' => $user->id, 'email' => $user->email, 'status' => LoginStatus::Logout]);

        $this->assertSame([$newer->id, $older->id], $user->loginActivities()->pluck('id')->all());
        $this->assertTrue($newer->user->is($user));
        $this->assertNull($newer->updated_at);

        $this->expectException(BusinessRuleException::class);
        $newer->update(['status' => LoginStatus::Failed]);
    }

    public function test_login_activities_are_prunable_after_the_retention_period(): void
    {
        $old = LoginActivity::create(['email' => 'old@headwayit.test', 'status' => LoginStatus::Failed]);
        LoginActivity::query()->whereKey($old->id)->toBase()->update(['created_at' => now()->subDays(LoginActivity::RETENTION_DAYS + 1)]);
        $recent = LoginActivity::create(['email' => 'new@headwayit.test', 'status' => LoginStatus::Failed]);

        $this->assertSame([$old->id], (new LoginActivity)->prunable()->pluck('id')->all());
        $this->assertNotNull($recent->fresh());
    }

    public function test_login_status_enum_options(): void
    {
        $this->assertSame(['success', 'failed', 'blocked', 'logout'], LoginStatus::values());
        $this->assertSame(['value' => 'blocked', 'label' => 'Blocked'], LoginStatus::options()[2]);
    }
}
