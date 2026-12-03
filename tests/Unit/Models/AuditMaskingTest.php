<?php

namespace Tests\Unit\Models;

use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditMaskingTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_payroll_and_identity_fields_are_masked_in_the_audit_trail(): void
    {
        $employee = Employee::factory()->create([
            'basic_salary' => '45000.00',
            'bank_name' => 'Dutch-Bangla Bank',
            'national_id' => '1990123456789',
            'bank_account_no' => '1234567890',
        ]);

        $created = AuditLog::query()
            ->where('auditable_type', $employee->getMorphClass())
            ->where('auditable_id', $employee->getKey())
            ->where('event', 'created')
            ->firstOrFail();

        foreach (['basic_salary', 'salary_type', 'bank_name', 'national_id', 'bank_account_no'] as $attribute) {
            $this->assertSame('********', $created->new_values[$attribute] ?? null, "{$attribute} must be masked");
        }
        $this->assertSame($employee->name, $created->new_values['name']);

        $employee->update(['basic_salary' => '50000.00', 'phone' => '01711000000']);

        $updated = AuditLog::query()
            ->where('auditable_id', $employee->getKey())
            ->where('auditable_type', $employee->getMorphClass())
            ->where('event', 'updated')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('********', $updated->old_values['basic_salary']);
        $this->assertSame('********', $updated->new_values['basic_salary']);
        $this->assertSame('01711000000', $updated->new_values['phone']);

        // Masking only affects the audit trail, never the model itself.
        $this->assertSame('50000.00', $employee->fresh()->basic_salary);
    }
}
