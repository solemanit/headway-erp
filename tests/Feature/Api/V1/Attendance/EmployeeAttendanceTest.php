<?php

namespace Tests\Feature\Api\V1\Attendance;

use App\Enums\EmployeeAttendanceStatus;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Today is Tuesday 15 Dec 2026 in every test: 8 Dec is the oldest date that can
 * be recorded without attendance.manage, 7 Dec is locked.
 */
class EmployeeAttendanceTest extends TestCase
{
    use RefreshDatabase;

    /** HR clerk: sees and records everyone's attendance. */
    private const array RECORDER = ['attendance.view', 'attendance.create', 'attendance.edit', 'employees.view'];

    private Department $academic;

    private Department $office;

    private Employee $arif;

    private Employee $bilkis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 10:00:00');

        $this->academic = Department::factory()->create(['name' => 'Academic']);
        $this->office = Department::factory()->create(['name' => 'Administration']);
        $this->arif = Employee::factory()->instructor()->create([
            'name' => 'Arif Rahman', 'department_id' => $this->academic->id, 'joining_date' => '2024-01-10',
        ]);
        $this->bilkis = Employee::factory()->create([
            'name' => 'Bilkis Akter', 'department_id' => $this->office->id, 'joining_date' => '2023-05-01',
        ]);
    }

    private function mark(Employee $employee, string $date, EmployeeAttendanceStatus $status, array $attributes = []): EmployeeAttendance
    {
        return EmployeeAttendance::factory()->status($status)->create([
            'employee_id' => $employee->id,
            'attendance_date' => $date,
            ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(string $date = '2026-12-14', ?array $records = null): array
    {
        return [
            'date' => $date,
            'records' => $records ?? [
                ['employee_id' => $this->arif->id, 'status' => 'present', 'check_in' => '08:55', 'check_out' => '17:10'],
                ['employee_id' => $this->bilkis->id, 'status' => 'leave', 'remarks' => 'Casual leave'],
            ],
        ];
    }

    // ------------------------------------------------------------- access

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/attendance/employees?date=2026-12-14'), 401);
        $this->assertApiError($this->postJson('/api/v1/attendance/employees', $this->payload()), 401);
    }

    public function test_users_without_attendance_permissions_are_forbidden(): void
    {
        $this->actingAsUserWithPermissions(['employees.view', 'employees.edit']);

        $this->assertApiError($this->getJson('/api/v1/attendance/employees?date=2026-12-14'), 403);
        $this->assertApiError($this->postJson('/api/v1/attendance/employees', $this->payload()), 403);
        $this->assertApiError($this->getJson('/api/v1/attendance/employees/monthly?month=2026-12'), 403);
        $this->assertApiError($this->getJson('/api/v1/attendance/employees/monthly/export?month=2026-12'), 403);
    }

    // -------------------------------------------------------------- sheet

    public function test_sheet_lists_active_staff_with_their_attendance(): void
    {
        $this->actingAsUserWithPermissions(self::RECORDER);
        Employee::factory()->resigned()->create(['joining_date' => '2022-01-01']);
        Employee::factory()->create(['joining_date' => '2026-12-20']);
        $recorder = User::factory()->create(['name' => 'HR Officer']);
        $this->mark($this->arif, '2026-12-14', EmployeeAttendanceStatus::Late, ['check_in' => '09:35:00', 'check_out' => '17:45:00', 'remarks' => 'Traffic', 'recorded_by' => $recorder->id]);

        $response = $this->getJson('/api/v1/attendance/employees?date=2026-12-14');

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.date', '2026-12-14')
            ->assertJsonPath('data.weekday', 'mon')
            ->assertJsonPath('data.is_future', false)
            ->assertJsonPath('data.is_locked', false)
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.employee.name', 'Arif Rahman')
            ->assertJsonPath('data.rows.0.employee.department.name', 'Academic')
            ->assertJsonPath('data.rows.0.employee.is_instructor', true)
            ->assertJsonPath('data.rows.0.status', 'late')
            ->assertJsonPath('data.rows.0.check_in', '09:35')
            ->assertJsonPath('data.rows.0.check_out', '17:45')
            ->assertJsonPath('data.rows.0.remarks', 'Traffic')
            ->assertJsonPath('data.rows.0.recorded_by.name', 'HR Officer')
            ->assertJsonPath('data.rows.1.employee.name', 'Bilkis Akter')
            ->assertJsonPath('data.rows.1.status', null)
            ->assertJsonPath('data.counts', [
                'total' => 2, 'unmarked' => 1, 'present' => 0, 'absent' => 0, 'late' => 1, 'half_day' => 0, 'leave' => 0, 'holiday' => 0, 'marked' => 1,
            ])
            ->assertJsonPath('data.can', ['record' => true, 'edit' => true, 'manage' => false, 'export' => false, 'view_all' => true]);

        $this->getJson("/api/v1/attendance/employees?date=2026-12-14&department_id={$this->office->id}")
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.employee.id', $this->bilkis->id);
        $this->getJson('/api/v1/attendance/employees?date=2026-12-14&instructors_only=1')
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.employee.id', $this->arif->id);
        $this->getJson('/api/v1/attendance/employees?date=2026-12-07')
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.can.record', false);
        $this->getJson('/api/v1/attendance/employees?date=2026-12-21')
            ->assertJsonCount(3, 'data.rows')
            ->assertJsonPath('data.is_future', true)
            ->assertJsonPath('data.can.record', false);

        $this->assertApiError($this->getJson('/api/v1/attendance/employees?date=2026/12/14&instructors_only=maybe'), 422)
            ->assertJsonValidationErrors(['date', 'instructors_only']);
    }

    public function test_staff_without_employees_view_only_see_their_own_attendance(): void
    {
        $user = User::factory()->create();
        $this->arif->update(['user_id' => $user->id]);
        $this->seedRolesAndPermissions();
        $user->assignRole('Employee');
        Sanctum::actingAs($user);
        $this->mark($this->arif, '2026-12-14', EmployeeAttendanceStatus::Present);
        $this->mark($this->bilkis, '2026-12-14', EmployeeAttendanceStatus::Absent);

        $this->assertApiSuccess($this->getJson('/api/v1/attendance/employees?date=2026-12-14'))
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.employee.id', $this->arif->id)
            ->assertJsonPath('data.can', ['record' => false, 'edit' => false, 'manage' => false, 'export' => false, 'view_all' => false]);

        $this->getJson('/api/v1/attendance/employees/monthly?month=2026-12')
            ->assertOk()
            ->assertJsonCount(1, 'data.employees')
            ->assertJsonPath('data.employees.0.employee.id', $this->arif->id)
            ->assertJsonPath('data.totals.marked', 1);

        $this->assertApiError($this->postJson('/api/v1/attendance/employees', $this->payload()), 403);

        // A login without a linked employee sees nobody.
        $this->actingAsRole('Employee');
        $this->getJson('/api/v1/attendance/employees?date=2026-12-14')->assertOk()->assertJsonCount(0, 'data.rows');
    }

    // ------------------------------------------------------------ record

    public function test_attendance_is_recorded_updated_and_audited(): void
    {
        $user = $this->actingAsUserWithPermissions(self::RECORDER);

        $this->assertApiSuccess($this->postJson('/api/v1/attendance/employees', $this->payload()))
            ->assertJsonPath('message', 'Attendance saved (2 new, 0 updated, 0 unchanged).')
            ->assertJsonPath('meta', ['created' => 2, 'updated' => 0, 'unchanged' => 0])
            ->assertJsonPath('data.rows.0.check_in', '08:55')
            ->assertJsonPath('data.rows.1.status', 'leave')
            ->assertJsonPath('data.counts.marked', 2);

        $arifMark = EmployeeAttendance::where('employee_id', $this->arif->id)->sole();
        $this->assertSame('08:55:00', $arifMark->check_in);
        $this->assertSame('17:10:00', $arifMark->check_out);
        $this->assertSame($user->id, $arifMark->recorded_by);
        $this->assertSame('Casual leave', EmployeeAttendance::where('employee_id', $this->bilkis->id)->value('remarks'));

        // Omitted times are kept; a status without times clears them.
        $this->assertApiSuccess($this->postJson('/api/v1/attendance/employees', $this->payload(records: [
            ['employee_id' => $this->arif->id, 'status' => 'half_day', 'check_out' => '13:00'],
            ['employee_id' => $this->bilkis->id, 'status' => 'leave'],
        ])))->assertJsonPath('meta', ['created' => 0, 'updated' => 1, 'unchanged' => 1]);

        $arifMark->refresh();
        $this->assertSame(EmployeeAttendanceStatus::HalfDay, $arifMark->status);
        $this->assertSame('08:55:00', $arifMark->check_in);
        $this->assertSame('13:00:00', $arifMark->check_out);

        $this->postJson('/api/v1/attendance/employees', $this->payload(records: [
            ['employee_id' => $this->arif->id, 'status' => 'absent'],
        ]))->assertOk();
        $arifMark->refresh();
        $this->assertNull($arifMark->check_in);
        $this->assertNull($arifMark->check_out);

        $logs = AuditLog::where('event', 'attendance.employees_recorded')->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertNull($logs[0]->auditable_id);
        $this->assertSame('2026-12-14', $logs[0]->meta['date']);
        $this->assertSame(2, $logs[0]->meta['created']);
        $this->assertSame([$this->arif->id, $this->bilkis->id], $logs[0]->meta['employee_ids']);
    }

    public function test_changing_recorded_attendance_requires_the_edit_permission(): void
    {
        $this->actingAsUserWithPermissions(['attendance.view', 'attendance.create', 'employees.view']);
        $this->mark($this->arif, '2026-12-14', EmployeeAttendanceStatus::Absent);

        $this->assertApiError($this->postJson('/api/v1/attendance/employees', $this->payload()), 403)
            ->assertJsonPath('message', 'You do not have permission to change attendance that has already been recorded.');
        $this->assertSame(0, EmployeeAttendance::where('employee_id', $this->bilkis->id)->count());

        $this->postJson('/api/v1/attendance/employees', $this->payload(records: [
            ['employee_id' => $this->bilkis->id, 'status' => 'present', 'check_in' => '09:00'],
        ]))->assertOk()->assertJsonPath('meta.created', 1)->assertJsonPath('data.can.edit', false);
    }

    public function test_recording_requires_create_and_employees_view(): void
    {
        $this->actingAsUserWithPermissions(['attendance.view', 'attendance.create']);

        $this->assertApiError($this->postJson('/api/v1/attendance/employees', $this->payload()), 403);
        $this->assertSame(0, EmployeeAttendance::count());
    }

    public function test_attendance_older_than_seven_days_is_locked_without_the_manage_permission(): void
    {
        $this->actingAsUserWithPermissions(self::RECORDER);

        $this->postJson('/api/v1/attendance/employees', $this->payload('2026-12-08'))->assertOk();
        $this->assertApiError($this->postJson('/api/v1/attendance/employees', $this->payload('2026-12-07')), 403)
            ->assertJsonPath('message', 'Attendance older than 7 days is locked. Only users with the attendance manage permission can change it.');

        $this->actingAsUserWithPermissions([...self::RECORDER, 'attendance.manage']);
        $this->assertApiSuccess($this->postJson('/api/v1/attendance/employees', $this->payload('2026-12-07')))
            ->assertJsonPath('data.can.manage', true)
            ->assertJsonPath('meta.created', 2);
    }

    public function test_record_validation(): void
    {
        $this->actingAsUserWithPermissions(self::RECORDER);
        $deleted = Employee::factory()->create();
        $deleted->delete();

        $this->assertApiError($this->postJson('/api/v1/attendance/employees', $this->payload('2026-12-16')), 422)
            ->assertJsonPath('errors.date.0', 'Attendance cannot be recorded for a future date.');

        $response = $this->postJson('/api/v1/attendance/employees', $this->payload(records: [
            ['employee_id' => $this->arif->id, 'status' => 'absent', 'check_in' => '09:00'],
            ['employee_id' => $this->bilkis->id, 'status' => 'present', 'check_in' => '17:00', 'check_out' => '09:00'],
            ['employee_id' => $deleted->id, 'status' => 'present', 'check_in' => '9am'],
            ['employee_id' => $this->arif->id, 'status' => 'travelling'],
        ]));

        $this->assertApiError($response, 422)->assertJsonValidationErrors([
            'records.0.check_in', 'records.1.check_out', 'records.2.employee_id', 'records.2.check_in', 'records.3.employee_id', 'records.3.status',
        ]);
        $errors = $response->json('errors');
        $this->assertSame(['Check-in and check-out times cannot be given for absent, leave or holiday.'], $errors['records.0.check_in']);
        $this->assertSame(['The check-out time must be after the check-in time.'], $errors['records.1.check_out']);
        $this->assertSame(['The check-in time must be in the format HH:MM.'], $errors['records.2.check_in']);

        $this->assertApiError($this->postJson('/api/v1/attendance/employees', ['date' => '2026-12-14', 'records' => []]), 422)
            ->assertJsonValidationErrors(['records']);
        $this->assertSame(0, EmployeeAttendance::count());
    }

    public function test_check_out_is_validated_against_the_stored_check_in(): void
    {
        $this->actingAsUserWithPermissions(self::RECORDER);
        $this->mark($this->arif, '2026-12-14', EmployeeAttendanceStatus::Present, ['check_in' => '10:00:00', 'check_out' => '18:00:00']);

        $response = $this->postJson('/api/v1/attendance/employees', $this->payload(records: [
            ['employee_id' => $this->arif->id, 'status' => 'present', 'check_out' => '09:30'],
        ]));

        $this->assertApiError($response, 422)->assertJsonPath('code', 'invalid_attendance_records');
        $this->assertSame(['The check-out time must be after the check-in time.'], $response->json('errors')['records.0.check_out']);
        $this->assertSame('18:00:00', EmployeeAttendance::where('employee_id', $this->arif->id)->value('check_out'));
    }

    public function test_only_active_employees_who_had_joined_can_be_marked(): void
    {
        $this->actingAsUserWithPermissions(self::RECORDER);
        $resigned = Employee::factory()->resigned()->create(['employee_code' => 'EMP-0042', 'name' => 'Rashed Karim']);
        $newcomer = Employee::factory()->create(['employee_code' => 'EMP-0043', 'name' => 'Nusrat Jahan', 'joining_date' => '2026-12-15']);

        $response = $this->postJson('/api/v1/attendance/employees', $this->payload(records: [
            ['employee_id' => $this->arif->id, 'status' => 'present'],
            ['employee_id' => $resigned->id, 'status' => 'present'],
            ['employee_id' => $newcomer->id, 'status' => 'present'],
        ]));

        $this->assertApiError($response, 422)
            ->assertJsonPath('code', 'invalid_attendance_records')
            ->assertJsonPath('errors', [
                'records.1.employee_id' => ['EMP-0042 Rashed Karim is Resigned; attendance can only be recorded for active employees.'],
                'records.2.employee_id' => ['EMP-0043 Nusrat Jahan joined on 2026-12-15.'],
            ]);
        $this->assertSame(0, EmployeeAttendance::count());
    }

    // ------------------------------------------------------------ monthly

    public function test_monthly_register_with_totals(): void
    {
        $this->actingAsUserWithPermissions(self::RECORDER);
        $this->mark($this->arif, '2026-12-01', EmployeeAttendanceStatus::Present);
        $this->mark($this->arif, '2026-12-02', EmployeeAttendanceStatus::Late);
        $this->mark($this->arif, '2026-12-03', EmployeeAttendanceStatus::Leave);
        $this->mark($this->bilkis, '2026-12-01', EmployeeAttendanceStatus::HalfDay);
        $this->mark($this->bilkis, '2026-11-30', EmployeeAttendanceStatus::Absent);

        // Former staff appear only in months where they have attendance.
        $leaver = Employee::factory()->create(['name' => 'Zakir Hossain', 'department_id' => $this->office->id]);
        $this->mark($leaver, '2026-12-01', EmployeeAttendanceStatus::Present);
        $leaver->update(['employment_status' => 'resigned']);
        $leaver->delete();
        Employee::factory()->resigned()->create();

        $response = $this->getJson('/api/v1/attendance/employees/monthly?month=2026-12');

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.month', '2026-12')
            ->assertJsonPath('data.month_label', 'December 2026')
            ->assertJsonCount(31, 'data.days')
            ->assertJsonPath('data.days.0.weekday', 'tue')
            ->assertJsonPath('data.days.0.is_class_day', null)
            ->assertJsonCount(3, 'data.employees')
            ->assertJsonPath('data.employees.0.employee.name', 'Arif Rahman')
            ->assertJsonPath('data.employees.0.statuses', ['2026-12-01' => 'present', '2026-12-02' => 'late', '2026-12-03' => 'leave'])
            ->assertJsonPath('data.employees.0.totals', ['present' => 1, 'absent' => 0, 'late' => 1, 'half_day' => 0, 'leave' => 1, 'holiday' => 0, 'marked' => 3])
            ->assertJsonPath('data.employees.1.totals.half_day', 1)
            ->assertJsonPath('data.employees.1.totals.absent', 0)
            ->assertJsonPath('data.employees.2.employee.name', 'Zakir Hossain')
            ->assertJsonPath('data.employees.2.employee.employment_status', 'resigned')
            ->assertJsonPath('data.totals', ['present' => 2, 'absent' => 0, 'late' => 1, 'half_day' => 1, 'leave' => 1, 'holiday' => 0, 'marked' => 5]);

        $this->getJson("/api/v1/attendance/employees/monthly?month=2026-12&department_id={$this->office->id}")
            ->assertJsonCount(2, 'data.employees')
            ->assertJsonPath('data.totals.marked', 2);
        $this->getJson('/api/v1/attendance/employees/monthly?month=2026-12&instructors_only=1')
            ->assertJsonCount(1, 'data.employees');

        $this->assertApiError($this->getJson('/api/v1/attendance/employees/monthly?month=December'), 422)
            ->assertJsonPath('errors.month.0', 'The month must be in the format YYYY-MM.');
    }

    // ------------------------------------------------------------- export

    public function test_monthly_register_exports_to_excel_and_pdf(): void
    {
        $this->actingAsUserWithPermissions(['attendance.view', 'attendance.export', 'employees.view']);
        $this->mark($this->arif, '2026-12-01', EmployeeAttendanceStatus::Present);

        Excel::fake();
        $this->get("/api/v1/attendance/employees/monthly/export?month=2026-12&department_id={$this->academic->id}")->assertOk();
        Excel::assertDownloaded('staff-attendance-december-2026-20261215-100000.xlsx');

        $response = $this->get('/api/v1/attendance/employees/monthly/export?month=2026-12&format=pdf&instructors_only=1');
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('staff-attendance-2026-12.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());

        $this->actingAsUserWithPermissions(self::RECORDER);
        $this->assertApiError($this->getJson('/api/v1/attendance/employees/monthly/export?month=2026-12'), 403);
    }
}
