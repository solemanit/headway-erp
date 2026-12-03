<?php

namespace Tests\Feature\Api\V1\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsersIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/users'), 401);
        $this->assertApiError($this->getJson('/api/v1/users/options'), 401);
    }

    public function test_requires_users_view_permission(): void
    {
        $this->actingAsRole('Accountant');

        $this->assertApiError($this->getJson('/api/v1/users'), 403)->assertJsonPath('message', 'This action is unauthorized.');
    }

    public function test_lists_users_paginated_with_roles_and_can_hints(): void
    {
        $actor = $this->actingAsUserWithPermissions(['users.view', 'users.edit'], ['name' => 'Actor']);
        User::factory()->withRoles('Accountant')->create(['name' => 'Bashir']);
        User::factory()->count(3)->create();

        $response = $this->getJson('/api/v1/users?per_page=2');

        $this->assertApiSuccess($response)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonStructure(['data' => [[
                'id', 'name', 'email', 'phone', 'avatar_url', 'status', 'status_label', 'roles',
                'is_super_admin', 'last_login_at', 'created_at', 'can' => ['edit', 'delete', 'manage', 'assign_roles'],
            ]]]);

        $rows = collect($this->getJson('/api/v1/users?per_page=100')->json('data'))->keyBy('name');
        $this->assertSame(['Accountant'], $rows['Bashir']['roles']);
        $this->assertFalse($rows['Bashir']['can']['edit'], 'Accountant holds permissions the actor lacks.');
        $this->assertFalse($rows['Actor']['can']['delete'], 'Never offered on yourself.');
        $this->assertTrue($rows['Actor']['can']['edit']);
        $this->assertSame($actor->id, $rows['Actor']['id']);
    }

    public function test_search_matches_name_email_and_phone(): void
    {
        $this->actingAsUserWithPermissions(['users.view'], ['name' => 'Zed Actor', 'email' => 'zed@headwayit.test', 'phone' => '01500000000']);
        User::factory()->create(['name' => 'Farhana Akter', 'email' => 'farhana@headwayit.test', 'phone' => '01811111111']);
        User::factory()->create(['name' => 'Jamal Uddin', 'email' => 'jamal@headwayit.test', 'phone' => '01922222222']);

        $this->getJson('/api/v1/users?search=farhana')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Farhana Akter');
        $this->getJson('/api/v1/users?search=jamal@')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Jamal Uddin');
        $this->getJson('/api/v1/users?search=019222')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Jamal Uddin');
    }

    public function test_filters_by_status_and_role(): void
    {
        $this->actingAsUserWithPermissions(['users.view']);
        User::factory()->inactive()->create(['name' => 'Inactive One']);
        User::factory()->withRoles('Instructor')->create(['name' => 'Teacher']);
        User::factory()->withRoles('Accountant')->create(['name' => 'Counter']);

        $this->getJson('/api/v1/users?filter[status]=inactive')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Inactive One')
            ->assertJsonPath('data.0.status_label', 'Inactive');

        $this->getJson('/api/v1/users?filter[role]=Instructor')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Teacher');
        $this->getJson('/api/v1/users?filter[role]=Instructor,Accountant')->assertJsonCount(2, 'data');

        $this->assertApiError($this->getJson('/api/v1/users?filter[status]=banned'), 422)->assertJsonValidationErrors('filter.status');
    }

    public function test_sorts_by_allowed_fields_only(): void
    {
        $this->actingAsUserWithPermissions(['users.view'], ['name' => 'Middle']);
        User::factory()->create(['name' => 'Alpha']);
        User::factory()->create(['name' => 'Zulu']);

        $this->getJson('/api/v1/users')->assertJsonPath('data.0.name', 'Alpha');
        $this->getJson('/api/v1/users?sort=-name')->assertJsonPath('data.0.name', 'Zulu');

        $this->assertApiError($this->getJson('/api/v1/users?sort=password'), 400);
        $this->assertApiError($this->getJson('/api/v1/users?filter[password]=x'), 400);
    }

    public function test_show_returns_a_user(): void
    {
        $this->actingAsUserWithPermissions(['users.view']);
        $user = User::factory()->withRoles('Manager')->create();

        $this->assertApiSuccess($this->getJson("/api/v1/users/{$user->id}"))
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.roles', ['Manager']);

        $this->assertApiError($this->getJson('/api/v1/users/999999'), 404)->assertJsonPath('message', 'Resource not found.');
    }

    public function test_options_returns_active_users_for_select_boxes(): void
    {
        $this->actingAsUserWithPermissions(['employees.create'], ['name' => 'Zed Actor', 'email' => 'zed@headwayit.test']);
        User::factory()->create(['name' => 'Anika Rahman', 'email' => 'anika@headwayit.test']);
        User::factory()->inactive()->create(['name' => 'Anwar Inactive', 'email' => 'anwar@headwayit.test']);

        $response = $this->getJson('/api/v1/users/options?search=an');

        $this->assertApiSuccess($response)
            ->assertJsonCount(1, 'data')
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => [[
                    'id' => User::where('email', 'anika@headwayit.test')->value('id'),
                    'label' => 'Anika Rahman · anika@headwayit.test',
                    'name' => 'Anika Rahman',
                    'email' => 'anika@headwayit.test',
                ]],
            ]);
    }

    public function test_options_are_capped_at_50_and_need_a_related_permission(): void
    {
        $this->actingAsUserWithPermissions(['users.view']);
        User::factory()->count(55)->create();

        $this->getJson('/api/v1/users/options')->assertOk()->assertJsonCount(50, 'data');

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/users/options'), 403);
    }
}
