<?php

namespace Tests\Feature\Api\V1\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_the_grouped_permission_matrix(): void
    {
        $this->actingAsUserWithPermissions(['roles.view']);

        $response = $this->getJson('/api/v1/permissions');

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.actions.0', ['key' => 'view', 'label' => 'View'])
            ->assertJsonPath('data.actions.7', ['key' => 'manage', 'label' => 'Manage'])
            ->assertJsonCount(8, 'data.actions')
            ->assertJsonPath('data.groups.0.name', 'System')
            ->assertJsonPath('data.groups.0.modules.0.key', 'dashboard')
            ->assertJsonPath('data.groups.0.modules.0.label', 'Dashboard')
            ->assertJsonPath('data.groups.0.modules.0.permissions.view', 'dashboard.view');

        $groups = collect($response->json('data.groups'));
        $this->assertSame(
            ['System', 'Academic', 'Students', 'Finance', 'Accounting', 'Reports', 'HR & Attendance'],
            $groups->pluck('name')->all(),
        );

        $names = $groups->flatMap(fn (array $group) => collect($group['modules'])->flatMap(fn (array $module) => array_values($module['permissions'])));
        $this->assertCount(216, $names);
        $this->assertEqualsCanonicalizing(Permission::pluck('name')->all(), $names->all(), 'Every listed permission exists.');

        $courses = $groups->firstWhere('name', 'Academic')['modules'][1];
        $this->assertSame('courses', $courses['key']);
        $this->assertSame([
            'view' => 'courses.view', 'create' => 'courses.create', 'edit' => 'courses.edit', 'delete' => 'courses.delete',
            'approve' => 'courses.approve', 'print' => 'courses.print', 'export' => 'courses.export', 'manage' => 'courses.manage',
        ], $courses['permissions']);
    }

    public function test_requires_roles_view(): void
    {
        $this->assertApiError($this->getJson('/api/v1/permissions'), 401);

        $this->actingAsRole('Accountant');
        $this->assertApiError($this->getJson('/api/v1/permissions'), 403);
    }
}
