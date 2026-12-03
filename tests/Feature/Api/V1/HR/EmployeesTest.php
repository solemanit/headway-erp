<?php

namespace Tests\Feature\Api\V1\HR;

use App\Enums\EmploymentStatus;
use App\Exports\ArrayExport;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class EmployeesTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;

    private Designation $designation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->department = Department::factory()->create(['name' => 'Academic Wing']);
        $this->designation = Designation::factory()->create(['department_id' => $this->department->id, 'name' => 'Senior Instructor']);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Tanvir Hasan',
            'email' => 'Tanvir@HeadwayIT.test',
            'phone' => '01711-223344',
            'gender' => 'male',
            'date_of_birth' => '1990-05-14',
            'national_id' => '1990123456789',
            'address' => 'House 12, Road 5, Dhanmondi, Dhaka',
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'joining_date' => '2024-01-10',
            'employment_type' => 'full_time',
            'is_instructor' => true,
            'salary_type' => 'monthly',
            'basic_salary' => '45000.5',
            'bank_name' => 'Dutch-Bangla Bank',
            'bank_account_no' => '1051100012345',
        ], $overrides);
    }

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/employees'), 401);
        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload()), 401);
    }

    public function test_employee_is_created_with_a_generated_code_and_masked_audit(): void
    {
        $this->actingAsUserWithPermissions(['employees.create', 'employees.edit']);

        $response = $this->postJson('/api/v1/employees', $this->payload());

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Employee created successfully.')
            ->assertJsonPath('data.employee_code', 'EMP-0001')
            ->assertJsonPath('data.email', 'tanvir@headwayit.test')
            ->assertJsonPath('data.employment_status', 'active')
            ->assertJsonPath('data.employment_type_label', 'Full Time')
            ->assertJsonPath('data.is_instructor', true)
            ->assertJsonPath('data.department.name', 'Academic Wing')
            ->assertJsonPath('data.designation.name', 'Senior Instructor')
            ->assertJsonPath('data.basic_salary', '45000.50')
            ->assertJsonPath('data.national_id', '1990123456789')
            ->assertJsonPath('data.bank_account_no', '1051100012345')
            ->assertJsonPath('data.photo_url', null);

        $this->postJson('/api/v1/employees', $this->payload(['name' => 'Second', 'email' => null]))
            ->assertCreated()
            ->assertJsonPath('data.employee_code', 'EMP-0002');

        $employee = Employee::where('employee_code', 'EMP-0001')->sole();
        $log = AuditLog::where('event', 'created')->where('auditable_type', Employee::class)->where('auditable_id', $employee->id)->sole();
        foreach (['basic_salary', 'salary_type', 'bank_name', 'bank_account_no', 'national_id'] as $field) {
            $this->assertSame('********', $log->new_values[$field], "{$field} must be masked in the audit log");
        }
        $this->assertSame('Tanvir Hasan', $log->new_values['name']);
    }

    public function test_sensitive_fields_are_hidden_without_employees_edit(): void
    {
        $employee = Employee::factory()->create(['basic_salary' => '50000.00']);
        $this->actingAsUserWithPermissions(['employees.view']);

        $response = $this->assertApiSuccess($this->getJson("/api/v1/employees/{$employee->id}"));

        foreach (['basic_salary', 'salary_type', 'bank_name', 'bank_account_no', 'national_id'] as $field) {
            $response->assertJsonMissingPath("data.{$field}");
        }
        $response->assertJsonPath('data.can.view_sensitive', false)->assertJsonPath('data.can.edit', false);

        $list = $this->assertApiSuccess($this->getJson('/api/v1/employees'));
        $list->assertJsonMissingPath('data.0.basic_salary');
    }

    public function test_store_validation(): void
    {
        $this->actingAsUserWithPermissions(['employees.create']);
        $otherDepartment = Department::factory()->create();

        $this->assertApiError($this->postJson('/api/v1/employees', [
            'name' => '',
            'email' => 'not-an-email',
            'phone' => 'abc',
            'gender' => 'unknown',
            'date_of_birth' => '2999-01-01',
            'employment_type' => 'freelance',
            'employment_status' => 'retired',
            'salary_type' => 'weekly',
            'basic_salary' => '-5',
            'department_id' => 999,
        ]), 422)->assertJsonValidationErrors([
            'name', 'email', 'phone', 'gender', 'date_of_birth', 'employment_type', 'employment_status',
            'salary_type', 'basic_salary', 'department_id',
        ]);

        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload(['department_id' => $otherDepartment->id])), 422)
            ->assertJsonPath('errors.designation_id.0', 'The designation does not belong to the selected department.');

        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload(['department_id' => null])), 422)
            ->assertJsonValidationErrors(['designation_id']);

        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload(['basic_salary' => '10.555'])), 422)
            ->assertJsonValidationErrors(['basic_salary']);
    }

    public function test_inactive_department_or_designation_cannot_be_newly_assigned(): void
    {
        $this->actingAsUserWithPermissions(['employees.create']);
        $inactiveDepartment = Department::factory()->inactive()->create();
        $inactiveDesignation = Designation::factory()->inactive()->create(['department_id' => $this->department->id]);

        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload(['department_id' => $inactiveDepartment->id, 'designation_id' => null])), 422)
            ->assertJsonPath('errors.department_id.0', 'The selected department is inactive.');
        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload(['designation_id' => $inactiveDesignation->id])), 422)
            ->assertJsonPath('errors.designation_id.0', 'The selected designation is inactive.');
    }

    public function test_a_login_can_be_linked_only_once_and_must_exist(): void
    {
        $this->actingAsUserWithPermissions(['employees.create', 'employees.edit']);
        $user = User::factory()->create();
        $deletedUser = User::factory()->create();
        $deletedUser->delete();
        Employee::factory()->create(['user_id' => $user->id]);

        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload(['user_id' => $user->id])), 422)
            ->assertJsonPath('errors.user_id.0', 'This user account is already linked to another employee.');
        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload(['user_id' => $deletedUser->id])), 422)
            ->assertJsonValidationErrors(['user_id']);

        $free = User::factory()->create(['name' => 'Linked Login']);
        $this->assertApiSuccess($this->postJson('/api/v1/employees', $this->payload(['user_id' => $free->id])), 201)
            ->assertJsonPath('data.user.id', $free->id)
            ->assertJsonPath('data.user.name', 'Linked Login');
    }

    public function test_store_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['employees.view']);

        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload()), 403);
    }

    public function test_sensitive_fields_can_only_be_set_with_employees_edit(): void
    {
        $this->actingAsUserWithPermissions(['employees.create', 'employees.view']);

        $this->assertApiError($this->postJson('/api/v1/employees', $this->payload()), 403)
            ->assertJsonPath('message', 'You do not have permission to set salary, bank or national ID details.');
        $this->assertApiError($this->postJson('/api/v1/employees', [
            'name' => 'Only Bank', 'department_id' => $this->department->id, 'bank_name' => 'Sonali Bank',
        ]), 403);
        $this->assertSame(0, Employee::count());

        $response = $this->postJson('/api/v1/employees', $this->payload([
            'national_id' => null, 'salary_type' => null, 'basic_salary' => null, 'bank_name' => '', 'bank_account_no' => null,
        ]));

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('data.employee_code', 'EMP-0001')
            ->assertJsonPath('data.can.view_sensitive', false)
            ->assertJsonMissingPath('data.basic_salary');

        $employee = Employee::sole();
        $this->assertSame('0.00', $employee->basic_salary);
        $this->assertSame('monthly', $employee->salary_type->value);
        $this->assertNull($employee->national_id);
        $this->assertNull($employee->bank_account_no);
    }

    public function test_update_changes_only_sent_fields_and_masks_salary_changes(): void
    {
        $this->actingAsUserWithPermissions(['employees.edit', 'employees.view']);
        $employee = Employee::factory()->create([
            'department_id' => $this->department->id,
            'designation_id' => $this->designation->id,
            'basic_salary' => '30000.00',
            'national_id' => '1234567890',
        ]);

        $this->assertApiSuccess($this->patchJson("/api/v1/employees/{$employee->id}", ['basic_salary' => '32000', 'employment_status' => 'on_leave']))
            ->assertJsonPath('message', 'Employee updated successfully.')
            ->assertJsonPath('data.basic_salary', '32000.00')
            ->assertJsonPath('data.employment_status', 'on_leave')
            ->assertJsonPath('data.national_id', '1234567890')
            ->assertJsonPath('data.designation_id', $this->designation->id);

        $log = AuditLog::where('event', 'updated')->where('auditable_type', Employee::class)->where('auditable_id', $employee->id)->latest('id')->first();
        $this->assertSame('********', $log->new_values['basic_salary']);
        $this->assertSame('********', $log->old_values['basic_salary']);
        $this->assertSame('on_leave', $log->new_values['employment_status']);
    }

    public function test_changing_department_requires_a_matching_designation(): void
    {
        $this->actingAsUserWithPermissions(['employees.edit']);
        $employee = Employee::factory()->create(['department_id' => $this->department->id, 'designation_id' => $this->designation->id]);
        $finance = Department::factory()->create();
        $accountant = Designation::factory()->create(['department_id' => $finance->id]);

        $this->assertApiError($this->patchJson("/api/v1/employees/{$employee->id}", ['department_id' => $finance->id]), 422)
            ->assertJsonValidationErrors(['designation_id']);

        $this->assertApiSuccess($this->patchJson("/api/v1/employees/{$employee->id}", ['department_id' => $finance->id, 'designation_id' => $accountant->id]))
            ->assertJsonPath('data.department_id', $finance->id)
            ->assertJsonPath('data.designation_id', $accountant->id);
    }

    public function test_update_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['employees.view', 'employees.create']);
        $employee = Employee::factory()->create();

        $this->assertApiError($this->patchJson("/api/v1/employees/{$employee->id}", ['name' => 'X']), 403);
    }

    public function test_index_filters_sorts_and_includes(): void
    {
        $this->actingAsUserWithPermissions(['employees.view']);
        $instructor = Employee::factory()->instructor()->withUser()->create([
            'name' => 'Arif Rahman', 'department_id' => $this->department->id, 'joining_date' => '2025-03-01', 'employment_type' => 'full_time',
        ]);
        Employee::factory()->create(['name' => 'Bina Akter', 'joining_date' => '2023-07-15', 'employment_type' => 'part_time']);
        Employee::factory()->resigned()->create(['name' => 'Chanchal Roy', 'joining_date' => '2020-02-01', 'employment_type' => 'contract']);

        $this->assertApiSuccess($this->getJson('/api/v1/employees?filter[is_instructor]=1&include=user'))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $instructor->id)
            ->assertJsonPath('data.0.user.id', $instructor->user_id);

        $this->getJson("/api/v1/employees?filter[department_id]={$this->department->id}")->assertJsonPath('meta.total', 1);
        $this->getJson("/api/v1/employees?filter[designation_id]={$instructor->designation_id}")->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/employees?filter[employment_status]=resigned')->assertJsonPath('data.0.name', 'Chanchal Roy');
        $this->getJson('/api/v1/employees?filter[employment_type]=part_time')->assertJsonPath('data.0.name', 'Bina Akter');
        $this->getJson('/api/v1/employees?filter[date_from]=2023-01-01&filter[date_to]=2024-12-31')
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Bina Akter');
        $this->getJson('/api/v1/employees?sort=-joining_date')->assertJsonPath('data.0.name', 'Arif Rahman');
        $this->getJson('/api/v1/employees?search=chanchal')->assertJsonPath('meta.total', 1);

        $this->assertApiError($this->getJson('/api/v1/employees?filter[date_from]=2024-12-31&filter[date_to]=2024-01-01'), 422);
        $this->assertApiError($this->getJson('/api/v1/employees?sort=basic_salary'), 400);
        $this->assertApiError($this->getJson('/api/v1/employees?include=attendances'), 400);
    }

    public function test_index_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['attendance.view']);

        $this->assertApiError($this->getJson('/api/v1/employees'), 403);
    }

    public function test_options_list_active_employees_with_instructor_filter(): void
    {
        $this->actingAsUserWithPermissions(['batches.create']);
        $instructor = Employee::factory()->instructor()->create(['name' => 'Arif Rahman', 'employee_code' => 'EMP-7001']);
        Employee::factory()->create(['name' => 'Bina Akter']);
        Employee::factory()->instructor()->resigned()->create(['name' => 'Gone Instructor']);

        $this->assertApiSuccess($this->getJson('/api/v1/employees/options?instructors_only=1'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $instructor->id)
            ->assertJsonPath('data.0.label', 'EMP-7001 · Arif Rahman · '.$instructor->designation->name);

        $this->getJson('/api/v1/employees/options')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/employees/options?search=bina')->assertJsonCount(1, 'data');

        $this->actingAsUserWithPermissions(['students.view']);
        $this->assertApiError($this->getJson('/api/v1/employees/options'), 403);
    }

    public function test_delete_is_refused_for_instructors_of_open_batches_and_staff_of_active_courses(): void
    {
        $this->actingAsUserWithPermissions(['employees.delete']);
        $teacher = Employee::factory()->instructor()->create();
        Batch::factory()->running()->create(['instructor_id' => $teacher->id]);
        $coordinator = Employee::factory()->create();
        Course::factory()->active()->create(['coordinator_id' => $coordinator->id]);

        $this->assertApiError($this->deleteJson("/api/v1/employees/{$teacher->id}"), 409)
            ->assertJsonPath('code', 'employee_in_use')
            ->assertJsonPath('message', 'This employee cannot be deleted because they teach 1 running or upcoming batch(es). Reassign them first or mark the employee as resigned.');
        $this->assertApiError($this->deleteJson("/api/v1/employees/{$coordinator->id}"), 409);

        $retired = Employee::factory()->instructor()->create();
        Batch::factory()->completed()->create(['instructor_id' => $retired->id]);
        Course::factory()->archived()->create(['instructor_id' => $retired->id]);
        $this->assertApiSuccess($this->deleteJson("/api/v1/employees/{$retired->id}"))->assertJsonPath('message', 'Employee deleted.');
        $this->assertSoftDeleted($retired);
    }

    public function test_delete_releases_the_linked_login_and_masks_the_audit(): void
    {
        $this->actingAsUserWithPermissions(['employees.delete', 'employees.create', 'employees.edit']);
        $employee = Employee::factory()->withUser()->create();
        $userId = $employee->user_id;

        $this->assertApiSuccess($this->deleteJson("/api/v1/employees/{$employee->id}"));

        $this->assertNull(Employee::withTrashed()->find($employee->id)->user_id);
        $log = AuditLog::where('event', 'soft_deleted')->where('auditable_type', Employee::class)->where('auditable_id', $employee->id)->sole();
        $this->assertSame('********', $log->old_values['basic_salary']);

        $this->postJson('/api/v1/employees', $this->payload(['user_id' => $userId]))->assertCreated();
    }

    public function test_delete_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['employees.edit']);
        $employee = Employee::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/employees/{$employee->id}"), 403);
    }

    public function test_export_includes_salary_only_for_users_who_may_see_it(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00'));
        Excel::fake();
        Employee::factory()->create(['name' => 'Arif Rahman', 'basic_salary' => '40000.00', 'department_id' => $this->department->id, 'designation_id' => $this->designation->id]);
        Employee::factory()->resigned()->create(['name' => 'Gone']);

        $this->actingAsUserWithPermissions(['employees.export']);
        $this->get('/api/v1/employees/export?format=xlsx&filter[employment_status]=active')->assertOk();
        Excel::assertDownloaded('employees-20261215-100000.xlsx', function (ArrayExport $export): bool {
            return ! in_array('Basic Salary', $export->headings(), true)
                && count($export->array()) === 1
                && $export->array()[0][1] === 'Arif Rahman';
        });

        $this->actingAsUserWithPermissions(['employees.export', 'employees.edit']);
        $this->get('/api/v1/employees/export?format=xlsx')->assertOk();
        Excel::assertDownloaded('employees-20261215-100000.xlsx', function (ArrayExport $export): bool {
            return in_array('Basic Salary', $export->headings(), true)
                && ! in_array('National ID', $export->headings(), true)
                && count($export->array()) === 2;
        });
    }

    public function test_export_pdf_and_validation(): void
    {
        Employee::factory()->count(2)->create();
        $this->actingAsUserWithPermissions(['employees.export']);

        $this->get('/api/v1/employees/export?format=pdf&filter[is_instructor]=0')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertApiError($this->getJson('/api/v1/employees/export?format=csv'), 422)->assertJsonValidationErrors(['format']);

        $this->actingAsUserWithPermissions(['employees.view']);
        $this->assertApiError($this->getJson('/api/v1/employees/export?format=xlsx'), 403);
    }

    public function test_resigning_is_reflected_in_options(): void
    {
        $this->actingAsUserWithPermissions(['employees.edit', 'employees.view']);
        $employee = Employee::factory()->instructor()->create();

        $this->patchJson("/api/v1/employees/{$employee->id}", ['employment_status' => EmploymentStatus::Resigned->value])->assertOk();

        $this->getJson('/api/v1/employees/options?instructors_only=1')->assertJsonCount(0, 'data');
    }
}
