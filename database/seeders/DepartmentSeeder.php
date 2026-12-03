<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Designation;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Seeder;

/**
 * Seeds the default departments and their designations. Idempotent, keyed by
 * department name and (department, designation name), soft-deleted rows
 * included (and left deleted); existing rows are not changed.
 */
class DepartmentSeeder extends Seeder
{
    /** @var array<string, array{code: string, description: string, designations: list<string>}> */
    public const array DEPARTMENTS = [
        'Administration' => [
            'code' => 'ADMIN',
            'description' => 'Management, general administration and office operations.',
            'designations' => ['Managing Director', 'Branch Manager', 'Administrative Officer', 'Office Assistant'],
        ],
        'Academic' => [
            'code' => 'ACAD',
            'description' => 'Course delivery, curriculum and student assessment.',
            'designations' => ['Head of Academics', 'Course Coordinator', 'Senior Instructor', 'Instructor'],
        ],
        'Accounts & Finance' => [
            'code' => 'FIN',
            'description' => 'Fee collection, expenses, payroll and financial reporting.',
            'designations' => ['Finance Manager', 'Accountant', 'Accounts Officer'],
        ],
        'Admission' => [
            'code' => 'ADMS',
            'description' => 'Student counselling, admission and enrollment.',
            'designations' => ['Admission Manager', 'Admission Officer', 'Student Counselor'],
        ],
        'IT Support' => [
            'code' => 'ITS',
            'description' => 'Computer labs, network and systems support.',
            'designations' => ['IT Support Engineer', 'Network Administrator', 'Lab Technician'],
        ],
    ];

    public function run(): void
    {
        AuditLogger::withoutAuditing(function (): void {
            foreach (self::DEPARTMENTS as $name => $definition) {
                $department = Department::withTrashed()->firstOrCreate(
                    ['name' => $name],
                    ['code' => $definition['code'], 'description' => $definition['description'], 'is_active' => true],
                );

                foreach ($definition['designations'] as $designation) {
                    Designation::withTrashed()->firstOrCreate(
                        ['department_id' => $department->getKey(), 'name' => $designation],
                        ['is_active' => true],
                    );
                }
            }
        });
    }
}
