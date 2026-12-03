<?php

namespace Tests\Feature\Api\V1\HR;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesignationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/designations'), 401);
    }

    public function test_index_filters_by_department_and_counts_employees(): void
    {
        $this->actingAsUserWithPermissions(['designations.view']);
        $academic = Department::factory()->create();
        $finance = Department::factory()->create();
        $instructor = Designation::factory()->create(['department_id' => $academic->id, 'name' => 'Instructor']);
        Designation::factory()->create(['department_id' => $finance->id, 'name' => 'Cashier']);
        Employee::factory()->create(['department_id' => $academic->id, 'designation_id' => $instructor->id]);

        $this->assertApiSuccess($this->getJson("/api/v1/designations?filter[department_id]={$academic->id}"))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Instructor')
            ->assertJsonPath('data.0.department.id', $academic->id)
            ->assertJsonPath('data.0.employees_count', 1);

        $this->getJson('/api/v1/designations?search=cash')->assertJsonPath('meta.total', 1);
        $this->actingAsUserWithPermissions(['departments.view']);
        $this->assertApiError($this->getJson('/api/v1/designations'), 403);
    }

    public function test_options_are_filterable_by_department(): void
    {
        $this->actingAsUserWithPermissions(['employees.edit']);
        $department = Department::factory()->create();
        Designation::factory()->create(['department_id' => $department->id, 'name' => 'Lab Assistant']);
        Designation::factory()->inactive()->create(['department_id' => $department->id, 'name' => 'Driver']);
        Designation::factory()->create(['name' => 'Receptionist']);

        $this->assertApiSuccess($this->getJson("/api/v1/designations/options?department_id={$department->id}"))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.label', 'Lab Assistant')
            ->assertJsonPath('data.0.department_id', $department->id);

        $this->assertApiError($this->getJson('/api/v1/designations/options?department_id=abc'), 422);
    }

    public function test_designation_name_is_unique_within_its_department(): void
    {
        $this->actingAsUserWithPermissions(['designations.create']);
        $academic = Department::factory()->create();
        $admission = Department::factory()->create();
        Designation::factory()->create(['department_id' => $academic->id, 'name' => 'Coordinator']);

        $this->assertApiError($this->postJson('/api/v1/designations', ['department_id' => $academic->id, 'name' => 'Coordinator']), 422)
            ->assertJsonPath('errors.name.0', 'This department already has a designation with this name.');

        $this->assertApiSuccess($this->postJson('/api/v1/designations', ['department_id' => $admission->id, 'name' => 'Coordinator']), 201)
            ->assertJsonPath('data.department.id', $admission->id)
            ->assertJsonPath('data.is_active', true);
    }

    public function test_store_validation(): void
    {
        $this->actingAsUserWithPermissions(['designations.create']);
        $deleted = Department::factory()->create();
        $deleted->delete();

        $this->assertApiError($this->postJson('/api/v1/designations', ['department_id' => $deleted->id, 'name' => str_repeat('x', 101)]), 422)
            ->assertJsonValidationErrors(['department_id', 'name']);
        $this->assertApiError($this->postJson('/api/v1/designations', []), 422)
            ->assertJsonValidationErrors(['department_id', 'name']);
    }

    public function test_moving_to_another_department_rechecks_the_name_and_is_refused_with_employees(): void
    {
        $this->actingAsUserWithPermissions(['designations.edit']);
        $from = Department::factory()->create();
        $to = Department::factory()->create();
        $designation = Designation::factory()->create(['department_id' => $from->id, 'name' => 'Officer']);
        Designation::factory()->create(['department_id' => $to->id, 'name' => 'Officer']);

        $this->assertApiError($this->patchJson("/api/v1/designations/{$designation->id}", ['department_id' => $to->id]), 422)
            ->assertJsonValidationErrors(['name']);

        $other = Department::factory()->create();
        Employee::factory()->create(['department_id' => $from->id, 'designation_id' => $designation->id]);

        $this->assertApiError($this->patchJson("/api/v1/designations/{$designation->id}", ['department_id' => $other->id]), 409)
            ->assertJsonPath('code', 'designation_in_use');

        $this->assertApiSuccess($this->patchJson("/api/v1/designations/{$designation->id}", ['name' => 'Senior Officer']))
            ->assertJsonPath('data.name', 'Senior Officer')
            ->assertJsonPath('data.department_id', $from->id);
    }

    public function test_delete_is_refused_while_employees_hold_it(): void
    {
        $this->actingAsUserWithPermissions(['designations.delete', 'designations.view']);
        $designation = Designation::factory()->create();
        Employee::factory()->create(['department_id' => $designation->department_id, 'designation_id' => $designation->id]);
        $free = Designation::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/designations/{$designation->id}"), 409)
            ->assertJsonPath('code', 'designation_in_use');
        $this->assertApiSuccess($this->deleteJson("/api/v1/designations/{$free->id}"))->assertJsonPath('message', 'Designation deleted.');
        $this->assertSoftDeleted($free);
        $this->assertApiError($this->getJson("/api/v1/designations/{$free->id}"), 404);
    }

    public function test_mutations_require_permissions(): void
    {
        $this->actingAsUserWithPermissions(['designations.view']);
        $designation = Designation::factory()->create();

        $this->assertApiError($this->postJson('/api/v1/designations', ['department_id' => $designation->department_id, 'name' => 'New']), 403);
        $this->assertApiError($this->patchJson("/api/v1/designations/{$designation->id}", ['name' => 'Renamed']), 403);
        $this->assertApiError($this->deleteJson("/api/v1/designations/{$designation->id}"), 403);
    }
}
