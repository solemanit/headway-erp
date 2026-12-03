<?php

namespace Tests\Unit\HR;

use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Employee;
use App\Models\User;
use App\Services\HR\EmployeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeServiceTest extends TestCase
{
    use RefreshDatabase;

    private EmployeeService $employees;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employees = app(EmployeeService::class);
    }

    public function test_no_blockers_for_an_employee_without_open_work(): void
    {
        $employee = Employee::factory()->instructor()->create();
        Batch::factory()->completed()->create(['instructor_id' => $employee->id]);
        Batch::factory()->cancelled()->create(['instructor_id' => $employee->id]);
        Course::factory()->archived()->create(['instructor_id' => $employee->id]);
        Course::factory()->draft()->create(['coordinator_id' => $employee->id]);

        $this->assertSame([], $this->employees->deletionBlockers($employee));
    }

    public function test_open_batches_and_active_courses_block_deletion(): void
    {
        $employee = Employee::factory()->instructor()->create();
        Batch::factory()->upcoming()->create(['instructor_id' => $employee->id]);
        Batch::factory()->running()->create(['instructor_id' => $employee->id]);
        Course::factory()->active()->create(['instructor_id' => $employee->id]);
        Course::factory()->active()->create(['coordinator_id' => $employee->id]);
        Course::factory()->active()->create(['instructor_id' => $employee->id, 'coordinator_id' => $employee->id]);

        $this->assertSame([
            'teach 2 running or upcoming batch(es)',
            'are the instructor or coordinator of 3 active course(s)',
        ], $this->employees->deletionBlockers($employee));

        try {
            $this->employees->delete($employee);
            $this->fail('Deleting an employee with open work must be refused.');
        } catch (BusinessRuleException $exception) {
            $this->assertSame(409, $exception->status());
            $this->assertSame('employee_in_use', $exception->errorCode());
        }

        $this->assertNotSoftDeleted($employee);
    }

    public function test_delete_releases_the_linked_login_and_masks_the_audit(): void
    {
        $user = User::factory()->create();
        $employee = Employee::factory()->create(['user_id' => $user->id, 'basic_salary' => '45000.00', 'bank_name' => 'Dutch-Bangla Bank']);

        $this->employees->delete($employee);

        $this->assertSoftDeleted($employee);
        $this->assertNull(Employee::withTrashed()->find($employee->id)->user_id);

        $log = AuditLog::where('auditable_type', Employee::class)->where('auditable_id', $employee->id)->where('event', 'soft_deleted')->sole();
        foreach (['basic_salary', 'bank_name', 'salary_type', 'national_id', 'bank_account_no'] as $field) {
            if (array_key_exists($field, (array) $log->old_values)) {
                $this->assertSame('********', $log->old_values[$field], "{$field} must be masked");
            }
        }
        $this->assertStringNotContainsString('45000', (string) json_encode($log->old_values));
    }

    public function test_update_masks_sensitive_values_but_not_ordinary_fields(): void
    {
        $employee = Employee::factory()->create(['name' => 'Old Name', 'basic_salary' => '30000.00', 'bank_name' => 'Sonali Bank']);

        $this->employees->update($employee, ['name' => 'New Name', 'basic_salary' => '35000.00', 'bank_name' => 'BRAC Bank']);

        $log = AuditLog::where('auditable_type', Employee::class)->where('auditable_id', $employee->id)->where('event', 'updated')->sole();
        $this->assertSame('Old Name', $log->old_values['name']);
        $this->assertSame('New Name', $log->new_values['name']);
        $this->assertSame('********', $log->old_values['basic_salary']);
        $this->assertSame('********', $log->new_values['basic_salary']);
        $this->assertSame('********', $log->new_values['bank_name']);
        $this->assertSame('35000.00', $employee->fresh()->basic_salary);
    }

    public function test_employee_codes_are_sequential(): void
    {
        $department = Employee::factory()->create()->department;
        $data = [
            'name' => 'Rafiq Islam',
            'department_id' => $department->id,
            'joining_date' => '2026-01-01',
            'employment_type' => 'full_time',
            'employment_status' => 'active',
        ];

        $first = $this->employees->create($data);
        $second = $this->employees->create([...$data, 'name' => 'Sumaiya Akter']);

        $this->assertSame('EMP-0001', $first->employee_code);
        $this->assertSame('EMP-0002', $second->employee_code);
    }
}
