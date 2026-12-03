<?php

namespace Tests\Unit\Students;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const array ABILITIES = [
        'viewAny', 'view', 'create', 'update', 'changeStatus', 'delete', 'print', 'export', 'options',
        'checkDuplicates', 'viewEnrollments', 'viewInvoices', 'viewPayments',
    ];

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function roles(): array
    {
        return [
            'Administrator' => ['Administrator', self::ABILITIES],
            'Manager' => ['Manager', [
                'viewAny', 'view', 'create', 'update', 'changeStatus', 'print', 'export', 'options',
                'checkDuplicates', 'viewEnrollments', 'viewInvoices', 'viewPayments',
            ]],
            'Admission Officer' => ['Admission Officer', [
                'viewAny', 'view', 'create', 'update', 'changeStatus', 'print', 'export', 'options',
                'checkDuplicates', 'viewEnrollments', 'viewInvoices', 'viewPayments',
            ]],
            'Accountant' => ['Accountant', ['viewAny', 'view', 'options', 'viewEnrollments', 'viewInvoices', 'viewPayments']],
            'Course Coordinator' => ['Course Coordinator', ['viewAny', 'view', 'print', 'options', 'viewEnrollments']],
            'Instructor' => ['Instructor', ['viewAny', 'view', 'options', 'viewEnrollments']],
            'Employee' => ['Employee', []],
        ];
    }

    /** @param  list<string>  $allowed */
    #[DataProvider('roles')]
    public function test_role_abilities(string $role, array $allowed): void
    {
        $this->seedRolesAndPermissions();
        $user = User::factory()->create();
        $user->assignRole($role);
        $student = Student::factory()->create();

        foreach (self::ABILITIES as $ability) {
            $target = in_array($ability, ['viewAny', 'create', 'export', 'options', 'checkDuplicates'], true) ? Student::class : $student;

            $this->assertSame(
                in_array($ability, $allowed, true),
                $user->can($ability, $target),
                "{$role} / {$ability}",
            );
        }
    }

    public function test_enrollment_staff_may_load_options_without_students_view(): void
    {
        $this->seedRolesAndPermissions();
        $user = User::factory()->create();
        $user->givePermissionTo('enrollments.create');

        $this->assertTrue($user->can('options', Student::class));
        $this->assertFalse($user->can('viewAny', Student::class));
    }

    public function test_history_abilities_need_both_permissions(): void
    {
        $this->seedRolesAndPermissions();
        $student = Student::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo(['invoices.view', 'payments.view', 'enrollments.view']);

        $this->assertFalse($user->can('viewInvoices', $student));
        $this->assertFalse($user->can('viewPayments', $student));
        $this->assertFalse($user->can('viewEnrollments', $student));

        $user->givePermissionTo('students.view');
        $user->refresh();

        $this->assertTrue($user->can('viewInvoices', $student));
        $this->assertTrue($user->can('viewPayments', $student));
        $this->assertTrue($user->can('viewEnrollments', $student));
    }

    public function test_super_admin_can_do_everything(): void
    {
        $this->seedRolesAndPermissions();
        $user = User::factory()->create();
        $user->assignRole(User::SUPER_ADMIN_ROLE);
        $student = Student::factory()->create();

        foreach (self::ABILITIES as $ability) {
            $this->assertTrue($user->can($ability, $student), $ability);
        }
    }
}
