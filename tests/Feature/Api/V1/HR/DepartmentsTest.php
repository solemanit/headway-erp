<?php

namespace Tests\Feature\Api\V1\HR;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/departments'), 401);
        $this->assertApiError($this->postJson('/api/v1/departments', ['name' => 'X']), 401);
    }

    public function test_index_lists_departments_with_counts_search_filter_and_sort(): void
    {
        $this->actingAsUserWithPermissions(['departments.view']);
        $academic = Department::factory()->create(['name' => 'Academic Wing', 'code' => 'ACW']);
        Department::factory()->create(['name' => 'Front Office', 'code' => 'FO', 'is_active' => false]);
        Employee::factory()->count(2)->create(['department_id' => $academic->id]);

        $response = $this->getJson('/api/v1/departments?sort=-employees_count');

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.name', 'Academic Wing')
            ->assertJsonPath('data.0.employees_count', 2)
            ->assertJsonPath('data.0.can.edit', false);

        $this->getJson('/api/v1/departments?search=front')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'FO');
        $this->getJson('/api/v1/departments?filter[is_active]=0')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Front Office');
        $this->assertApiError($this->getJson('/api/v1/departments?sort=description'), 400);
        $this->assertApiError($this->getJson('/api/v1/departments?filter[is_active]=maybe'), 422);
    }

    public function test_index_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['employees.view']);

        $this->assertApiError($this->getJson('/api/v1/departments'), 403);
    }

    public function test_options_return_active_departments_for_employee_forms(): void
    {
        $this->actingAsUserWithPermissions(['employees.create']);
        Department::factory()->create(['name' => 'Placement Cell', 'code' => 'PLC']);
        Department::factory()->inactive()->create(['name' => 'Old Wing']);

        $this->assertApiSuccess($this->getJson('/api/v1/departments/options'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.label', 'Placement Cell (PLC)');

        $this->actingAsUserWithPermissions(['courses.view']);
        $this->assertApiError($this->getJson('/api/v1/departments/options'), 403);
    }

    public function test_department_can_be_created_and_is_audited(): void
    {
        $this->actingAsUserWithPermissions(['departments.create']);

        $response = $this->postJson('/api/v1/departments', [
            'name' => 'Training & Development',
            'code' => 'trd',
            'description' => 'Staff training.',
        ]);

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Department created successfully.')
            ->assertJsonPath('data.code', 'TRD')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.employees_count', 0);

        $department = Department::where('name', 'Training & Development')->sole();
        $this->assertSame(1, AuditLog::where('event', 'created')->where('auditable_id', $department->id)->where('auditable_type', Department::class)->count());
    }

    public function test_store_validation_and_uniqueness_including_deleted_departments(): void
    {
        $this->actingAsUserWithPermissions(['departments.create']);
        $deleted = Department::factory()->create(['name' => 'Archive', 'code' => 'ARC']);
        $deleted->delete();

        $this->assertApiError($this->postJson('/api/v1/departments', ['name' => '', 'code' => 'bad code!', 'is_active' => 'nope']), 422)
            ->assertJsonValidationErrors(['name', 'code', 'is_active']);

        $this->assertApiError($this->postJson('/api/v1/departments', ['name' => 'Archive', 'code' => 'arc']), 422)
            ->assertJsonPath('errors.name.0', 'This name is already used by another department.')
            ->assertJsonPath('errors.code.0', 'This code is already used by another department.');
    }

    public function test_store_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['departments.view']);

        $this->assertApiError($this->postJson('/api/v1/departments', ['name' => 'X']), 403);
    }

    public function test_department_can_be_partially_updated(): void
    {
        $this->actingAsUserWithPermissions(['departments.edit', 'departments.view']);
        $department = Department::factory()->create(['name' => 'Marketing', 'code' => 'MKT']);

        $this->assertApiSuccess($this->patchJson("/api/v1/departments/{$department->id}", ['is_active' => false]))
            ->assertJsonPath('data.name', 'Marketing')
            ->assertJsonPath('data.is_active', false);

        $this->assertApiSuccess($this->putJson("/api/v1/departments/{$department->id}", ['name' => 'Marketing & Sales', 'code' => 'MKT']))
            ->assertJsonPath('data.name', 'Marketing & Sales');

        $this->assertApiSuccess($this->getJson("/api/v1/departments/{$department->id}"))->assertJsonPath('data.code', 'MKT');
    }

    public function test_delete_is_refused_while_employees_belong_to_the_department(): void
    {
        $this->actingAsUserWithPermissions(['departments.delete']);
        $department = Department::factory()->create();
        Employee::factory()->create(['department_id' => $department->id]);

        $this->assertApiError($this->deleteJson("/api/v1/departments/{$department->id}"), 409)
            ->assertJsonPath('code', 'department_in_use');
        $this->assertNotSoftDeleted($department);
    }

    public function test_delete_soft_deletes_the_department_and_its_designations(): void
    {
        $this->actingAsUserWithPermissions(['departments.delete']);
        $department = Department::factory()->create();
        $designation = Designation::factory()->create(['department_id' => $department->id]);

        $this->assertApiSuccess($this->deleteJson("/api/v1/departments/{$department->id}"))
            ->assertJsonPath('message', 'Department deleted.');

        $this->assertSoftDeleted($department);
        $this->assertSoftDeleted($designation);
        $this->assertApiError($this->deleteJson("/api/v1/departments/{$department->id}"), 404);
    }

    public function test_delete_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['departments.edit']);
        $department = Department::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/departments/{$department->id}"), 403);
    }
}
