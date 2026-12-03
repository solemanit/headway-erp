<?php

namespace Tests\Feature\Api\V1\Attendance;

use App\Enums\StudentAttendanceStatus;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * Today is Tuesday 15 Dec 2026 in every test: 8 Dec is the oldest date that can
 * be recorded without attendance.manage, 7 Dec is locked.
 */
class StudentAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Employee $instructor;

    private Batch $batch;

    private Enrollment $amina;

    private Enrollment $bashir;

    private Enrollment $chanchal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 10:00:00');

        $course = Course::factory()->active()->create(['code' => 'WEB-1001']);
        $this->instructor = Employee::factory()->instructor()->create();
        $this->batch = Batch::factory()->running()->create([
            'code' => 'WEB-1001-B01',
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'start_date' => '2026-11-01',
            'end_date' => '2027-03-31',
            'class_days' => ['sat', 'mon', 'wed'],
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);

        $this->amina = $this->enroll('Amina Khatun');
        $this->bashir = $this->enroll('Bashir Ahmed');
        $this->chanchal = $this->enroll('Chanchal Das');
    }

    private function enroll(string $name, ?Batch $batch = null): Enrollment
    {
        return Enrollment::factory()->forBatch($batch ?? $this->batch)->create([
            'student_id' => Student::factory()->create(['name' => $name])->id,
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(string $date = '2026-12-14', ?array $records = null): array
    {
        return [
            'batch_id' => $this->batch->id,
            'date' => $date,
            'records' => $records ?? [
                ['enrollment_id' => $this->amina->id, 'status' => 'present'],
                ['enrollment_id' => $this->bashir->id, 'status' => 'late', 'remarks' => '  Traffic jam  '],
                ['enrollment_id' => $this->chanchal->id, 'status' => 'absent'],
            ],
        ];
    }

    private function mark(Enrollment $enrollment, string $date, StudentAttendanceStatus $status): StudentAttendance
    {
        return StudentAttendance::factory()->forEnrollment($enrollment)->create([
            'attendance_date' => $date,
            'status' => $status,
            'remarks' => null,
        ]);
    }

    /** A user with the Instructor role linked to the batch's instructor. */
    private function actingAsBatchInstructor(): User
    {
        $user = $this->actingAsRole('Instructor');
        $this->instructor->update(['user_id' => $user->id]);

        return $user;
    }

    // ------------------------------------------------------------- access

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-14"), 401);
        $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload()), 401);
        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly?batch_id={$this->batch->id}&month=2026-12"), 401);
    }

    public function test_users_without_attendance_permissions_are_forbidden(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit', 'students.view']);

        $this->assertApiError($this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-14"), 403);
        $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload()), 403);
        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly?batch_id={$this->batch->id}&month=2026-12"), 403);
        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly/export?batch_id={$this->batch->id}&month=2026-12"), 403);
    }

    // -------------------------------------------------------------- sheet

    public function test_sheet_lists_the_active_students_with_their_marks(): void
    {
        $this->actingAsRole('Course Coordinator');
        Enrollment::factory()->forBatch($this->batch)->cancelled()->create();
        $recorder = User::factory()->create(['name' => 'Office Admin']);
        StudentAttendance::factory()->forEnrollment($this->bashir)->create([
            'attendance_date' => '2026-12-14', 'status' => StudentAttendanceStatus::Late, 'remarks' => 'Bus delay', 'recorded_by' => $recorder->id,
        ]);
        $this->mark($this->amina, '2026-12-12', StudentAttendanceStatus::Absent);

        $response = $this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-14");

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.batch.code', 'WEB-1001-B01')
            ->assertJsonPath('data.batch.start_time', '09:00')
            ->assertJsonPath('data.date', '2026-12-14')
            ->assertJsonPath('data.weekday', 'mon')
            ->assertJsonPath('data.is_class_day', true)
            ->assertJsonPath('data.is_within_schedule', true)
            ->assertJsonPath('data.is_future', false)
            ->assertJsonPath('data.is_locked', false)
            ->assertJsonPath('data.batch_accepts_attendance', true)
            ->assertJsonCount(3, 'data.rows')
            ->assertJsonPath('data.rows.0.enrollment_id', $this->amina->id)
            ->assertJsonPath('data.rows.0.student.name', 'Amina Khatun')
            ->assertJsonPath('data.rows.0.status', null)
            ->assertJsonPath('data.rows.1.status', 'late')
            ->assertJsonPath('data.rows.1.status_label', 'Late')
            ->assertJsonPath('data.rows.1.remarks', 'Bus delay')
            ->assertJsonPath('data.rows.1.recorded_by.name', 'Office Admin')
            ->assertJsonPath('data.counts', [
                'total' => 3, 'unmarked' => 2, 'present' => 0, 'absent' => 0, 'late' => 1, 'excused' => 0, 'marked' => 1, 'percentage' => 100,
            ])
            ->assertJsonPath('data.can', ['record' => true, 'edit' => true, 'manage' => false, 'export' => true]);

        $this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-15")
            ->assertJsonPath('data.is_class_day', false)
            ->assertJsonPath('data.can.record', true);

        $this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-07")
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.can.record', false);

        $this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-16")
            ->assertJsonPath('data.is_future', true)
            ->assertJsonPath('data.can.record', false);
    }

    public function test_sheet_validation(): void
    {
        $this->actingAsRole('Course Coordinator');
        $deleted = Batch::factory()->create();
        $deleted->delete();

        $this->assertApiError($this->getJson('/api/v1/attendance/students'), 422)->assertJsonValidationErrors(['batch_id', 'date']);
        $this->assertApiError($this->getJson("/api/v1/attendance/students?batch_id={$deleted->id}&date=14-12-2026"), 422)
            ->assertJsonValidationErrors(['batch_id', 'date']);
    }

    // ------------------------------------------------------------ record

    public function test_attendance_is_recorded_updated_and_audited(): void
    {
        $user = $this->actingAsRole('Course Coordinator');

        $response = $this->postJson('/api/v1/attendance/students', $this->payload());

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Attendance saved (3 new, 0 updated, 0 unchanged).')
            ->assertJsonPath('meta', ['created' => 3, 'updated' => 0, 'unchanged' => 0])
            ->assertJsonPath('data.counts.marked', 3)
            ->assertJsonPath('data.counts.percentage', 66.67)
            ->assertJsonPath('data.rows.1.remarks', 'Traffic jam');

        $bashirMark = StudentAttendance::where('enrollment_id', $this->bashir->id)->sole();
        $this->assertSame('2026-12-14', $bashirMark->attendance_date->toDateString());
        $this->assertSame($this->bashir->student_id, $bashirMark->student_id);
        $this->assertSame($this->batch->id, $bashirMark->batch_id);
        $this->assertSame($user->id, $bashirMark->recorded_by);

        // Remarks are kept when the key is left out and cleared when sent as null.
        $this->assertApiSuccess($this->postJson('/api/v1/attendance/students', $this->payload(records: [
            ['enrollment_id' => $this->amina->id, 'status' => 'present'],
            ['enrollment_id' => $this->bashir->id, 'status' => 'present'],
            ['enrollment_id' => $this->chanchal->id, 'status' => 'excused', 'remarks' => 'Medical leave'],
        ])))->assertJsonPath('message', 'Attendance saved (0 new, 2 updated, 1 unchanged).');

        $this->assertSame('Traffic jam', $bashirMark->fresh()->remarks);
        $this->assertSame(StudentAttendanceStatus::Present, $bashirMark->fresh()->status);

        $this->postJson('/api/v1/attendance/students', $this->payload(records: [
            ['enrollment_id' => $this->bashir->id, 'status' => 'present', 'remarks' => null],
        ]))->assertJsonPath('meta.updated', 1);
        $this->assertNull($bashirMark->fresh()->remarks);

        $this->postJson('/api/v1/attendance/students', $this->payload(records: [
            ['enrollment_id' => $this->bashir->id, 'status' => 'present'],
        ]))->assertJsonPath('meta', ['created' => 0, 'updated' => 0, 'unchanged' => 1]);

        $this->assertSame(3, StudentAttendance::count());
        $logs = AuditLog::where('event', 'attendance.students_recorded')->where('auditable_id', $this->batch->id)->orderBy('id')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(['date' => '2026-12-14', 'created' => 3, 'updated' => 0, 'unchanged' => 0], $logs[0]->meta);
    }

    public function test_changing_recorded_attendance_requires_the_edit_permission(): void
    {
        $this->actingAsUserWithPermissions(['attendance.view', 'attendance.create', 'batches.edit']);
        $this->mark($this->amina, '2026-12-14', StudentAttendanceStatus::Absent);

        $this->assertApiSuccess($this->postJson('/api/v1/attendance/students', $this->payload(records: [
            ['enrollment_id' => $this->amina->id, 'status' => 'absent'],
            ['enrollment_id' => $this->bashir->id, 'status' => 'present'],
        ])))->assertJsonPath('meta', ['created' => 1, 'updated' => 0, 'unchanged' => 1])
            ->assertJsonPath('data.can.edit', false);

        $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload(records: [
            ['enrollment_id' => $this->amina->id, 'status' => 'present'],
            ['enrollment_id' => $this->chanchal->id, 'status' => 'present'],
        ])), 403)->assertJsonPath('message', 'You do not have permission to change attendance that has already been recorded.');

        $this->assertSame(StudentAttendanceStatus::Absent, StudentAttendance::where('enrollment_id', $this->amina->id)->sole()->status);
        $this->assertSame(0, StudentAttendance::where('enrollment_id', $this->chanchal->id)->count());
    }

    public function test_attendance_older_than_seven_days_is_locked_without_the_manage_permission(): void
    {
        $this->actingAsRole('Course Coordinator');

        $this->postJson('/api/v1/attendance/students', $this->payload('2026-12-08'))->assertOk();
        $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload('2026-12-07')), 403)
            ->assertJsonPath('message', 'Attendance older than 7 days is locked. Only users with the attendance manage permission can change it.');

        $this->actingAsUserWithPermissions(['attendance.view', 'attendance.create', 'attendance.edit', 'attendance.manage', 'batches.edit']);
        $this->assertApiSuccess($this->postJson('/api/v1/attendance/students', $this->payload('2026-12-07')))
            ->assertJsonPath('data.is_locked', true)
            ->assertJsonPath('data.can.manage', true)
            ->assertJsonPath('data.can.record', true);
        $this->assertSame(3, StudentAttendance::where('attendance_date', '2026-12-07')->count());
    }

    public function test_instructors_only_reach_the_batches_they_teach(): void
    {
        $this->actingAsBatchInstructor();
        $otherBatch = Batch::factory()->running()->create(['start_date' => '2026-11-01']);
        $otherEnrollment = $this->enroll('Dipa Roy', $otherBatch);

        $this->assertApiSuccess($this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-14"))
            ->assertJsonPath('data.can', ['record' => true, 'edit' => true, 'manage' => false, 'export' => false]);
        $this->postJson('/api/v1/attendance/students', $this->payload())->assertOk();
        $this->getJson("/api/v1/attendance/students/monthly?batch_id={$this->batch->id}&month=2026-12")->assertOk();

        $this->assertApiError($this->getJson("/api/v1/attendance/students?batch_id={$otherBatch->id}&date=2026-12-14"), 403)
            ->assertJsonPath('message', 'You can only access the attendance of batches you teach.');
        $this->assertApiError($this->postJson('/api/v1/attendance/students', [
            'batch_id' => $otherBatch->id,
            'date' => '2026-12-14',
            'records' => [['enrollment_id' => $otherEnrollment->id, 'status' => 'present']],
        ]), 403);
        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly?batch_id={$otherBatch->id}&month=2026-12"), 403);

        // An instructor login without a linked employee reaches no batch.
        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-14"), 403);
    }

    public function test_only_running_or_completed_batches_accept_attendance(): void
    {
        $this->actingAsRole('Course Coordinator');

        foreach (['upcoming', 'cancelled'] as $status) {
            $this->batch->update(['status' => $status]);

            $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload()), 409)
                ->assertJsonPath('code', 'batch_not_in_session');
            $this->getJson("/api/v1/attendance/students?batch_id={$this->batch->id}&date=2026-12-14")
                ->assertJsonPath('data.batch_accepts_attendance', false)
                ->assertJsonPath('data.can.record', false);
        }

        $this->batch->update(['status' => 'completed']);
        $this->postJson('/api/v1/attendance/students', $this->payload())->assertOk()->assertJsonPath('meta.created', 3);
        $this->assertSame(3, StudentAttendance::where('batch_id', $this->batch->id)->count());
    }

    public function test_the_date_must_not_be_in_the_future_or_outside_the_batch_schedule(): void
    {
        $this->actingAsUserWithPermissions(['attendance.view', 'attendance.create', 'attendance.edit', 'attendance.manage', 'batches.edit']);

        $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload('2026-12-16')), 422)
            ->assertJsonPath('errors.date.0', 'Attendance cannot be recorded for a future date.');

        $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload('2026-10-31')), 422)
            ->assertJsonPath('code', 'outside_batch_schedule')
            ->assertJsonPath('errors.date.0', 'The date must be within the batch schedule (2026-11-01 – 2027-03-31).');

        $this->assertSame(0, StudentAttendance::count());
    }

    public function test_every_enrollment_must_be_active_in_the_batch(): void
    {
        $this->actingAsRole('Course Coordinator');
        $elsewhere = $this->enroll('Dipa Roy', Batch::factory()->running()->create());
        $cancelled = Enrollment::factory()->forBatch($this->batch)->cancelled()->create();

        $response = $this->postJson('/api/v1/attendance/students', $this->payload(records: [
            ['enrollment_id' => $this->amina->id, 'status' => 'present'],
            ['enrollment_id' => $elsewhere->id, 'status' => 'present'],
            ['enrollment_id' => $cancelled->id, 'status' => 'absent'],
            ['enrollment_id' => 999999, 'status' => 'absent'],
        ]));

        $this->assertApiError($response, 422)
            ->assertJsonPath('code', 'invalid_attendance_records')
            ->assertJsonPath('errors', [
                'records.1.enrollment_id' => ['This enrollment is not assigned to the batch.'],
                'records.2.enrollment_id' => ["Enrollment {$cancelled->enrollment_no} is Cancelled; attendance can only be recorded for active enrollments."],
                'records.3.enrollment_id' => ['This enrollment is not assigned to the batch.'],
            ]);
        $this->assertSame(0, StudentAttendance::count());
    }

    public function test_record_validation(): void
    {
        $this->actingAsRole('Course Coordinator');

        $this->assertApiError($this->postJson('/api/v1/attendance/students', []), 422)
            ->assertJsonValidationErrors(['batch_id', 'date', 'records']);

        $this->assertApiError($this->postJson('/api/v1/attendance/students', $this->payload(records: [
            ['enrollment_id' => $this->amina->id, 'status' => 'sick', 'remarks' => str_repeat('x', 256)],
            ['enrollment_id' => $this->amina->id, 'status' => 'present'],
            ['status' => 'present'],
        ])), 422)->assertJsonValidationErrors([
            'records.0.status', 'records.0.remarks', 'records.0.enrollment_id', 'records.1.enrollment_id', 'records.2.enrollment_id',
        ]);
    }

    // ------------------------------------------------------------ monthly

    public function test_monthly_register_with_totals_and_percentages(): void
    {
        $this->actingAsRole('Course Coordinator');
        foreach (['2026-12-02' => 'present', '2026-12-05' => 'late', '2026-12-07' => 'absent', '2026-12-09' => 'present'] as $date => $status) {
            $this->mark($this->amina, $date, StudentAttendanceStatus::from($status));
        }
        $this->mark($this->bashir, '2026-12-02', StudentAttendanceStatus::Excused);
        $this->mark($this->bashir, '2026-11-30', StudentAttendanceStatus::Absent);

        // A student who has left the batch still appears with the days they attended.
        $leaver = $this->enroll('Zahid Hasan');
        $this->mark($leaver, '2026-12-02', StudentAttendanceStatus::Present);
        $leaver->update(['status' => 'cancelled']);

        $response = $this->getJson("/api/v1/attendance/students/monthly?batch_id={$this->batch->id}&month=2026-12");

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.month', '2026-12')
            ->assertJsonPath('data.month_label', 'December 2026')
            ->assertJsonCount(31, 'data.days')
            ->assertJsonPath('data.days.1', [
                'date' => '2026-12-02', 'day' => 2, 'weekday' => 'wed', 'is_class_day' => true, 'is_within_schedule' => true, 'is_future' => false,
            ])
            ->assertJsonPath('data.days.15.is_future', true)
            ->assertJsonPath('data.class_days_count', 13)
            ->assertJsonPath('data.marked_days_count', 4)
            ->assertJsonCount(4, 'data.students')
            ->assertJsonPath('data.students.0.student.name', 'Amina Khatun')
            ->assertJsonPath('data.students.0.in_batch', true)
            ->assertJsonPath('data.students.0.statuses', [
                '2026-12-02' => 'present', '2026-12-05' => 'late', '2026-12-07' => 'absent', '2026-12-09' => 'present',
            ])
            ->assertJsonPath('data.students.0.totals', ['present' => 2, 'absent' => 1, 'late' => 1, 'excused' => 0, 'marked' => 4, 'percentage' => 75])
            ->assertJsonPath('data.students.1.totals.percentage', 0)
            ->assertJsonPath('data.students.1.totals.marked', 1)
            ->assertJsonPath('data.students.2.statuses', [])
            ->assertJsonPath('data.students.2.totals.percentage', null)
            ->assertJsonPath('data.students.3.student.name', 'Zahid Hasan')
            ->assertJsonPath('data.students.3.in_batch', false)
            ->assertJsonPath('data.students.3.enrollment_status', 'cancelled')
            ->assertJsonPath('data.totals', ['present' => 3, 'absent' => 1, 'late' => 1, 'excused' => 1, 'marked' => 6, 'percentage' => 66.67]);

        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly?batch_id={$this->batch->id}&month=2026-13"), 422)
            ->assertJsonPath('errors.month.0', 'The month must be in the format YYYY-MM.');
    }

    // ------------------------------------------------------------- export

    public function test_monthly_register_exports_to_excel_and_pdf(): void
    {
        $this->actingAsRole('Course Coordinator');
        $this->mark($this->amina, '2026-12-02', StudentAttendanceStatus::Present);

        Excel::fake();
        $this->get("/api/v1/attendance/students/monthly/export?batch_id={$this->batch->id}&month=2026-12")->assertOk();
        Excel::assertDownloaded('student-attendance-web-1001-b01-december-2026-20261215-100000.xlsx');

        $response = $this->get("/api/v1/attendance/students/monthly/export?batch_id={$this->batch->id}&month=2026-12&format=pdf");
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('student-attendance-WEB-1001-B01-2026-12.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());

        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly/export?batch_id={$this->batch->id}&month=2026-12&format=csv"), 422)
            ->assertJsonValidationErrors(['format']);
    }

    public function test_export_requires_the_export_permission_and_batch_scope(): void
    {
        $this->actingAsBatchInstructor();
        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly/export?batch_id={$this->batch->id}&month=2026-12"), 403);

        $this->actingAsUserWithPermissions(['attendance.view', 'attendance.export']);
        $this->assertApiError($this->getJson("/api/v1/attendance/students/monthly/export?batch_id={$this->batch->id}&month=2026-12"), 403);

        $teacher = User::factory()->create();
        $teacher->givePermissionTo(['attendance.view', 'attendance.export']);
        $this->instructor->update(['user_id' => $teacher->id]);
        Sanctum::actingAs($teacher);
        Excel::fake();
        $this->get("/api/v1/attendance/students/monthly/export?batch_id={$this->batch->id}&month=2026-12")->assertOk();
    }
}
