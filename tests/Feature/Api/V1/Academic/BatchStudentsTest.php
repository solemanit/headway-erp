<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchStudentsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->active()->create();
        $this->batch = Batch::factory()->running()->create(['course_id' => $this->course->id, 'capacity' => 3]);
    }

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson("/api/v1/batches/{$this->batch->id}/students"), 401);
    }

    public function test_students_are_listed_with_attendance_percentage(): void
    {
        $this->actingAsUserWithPermissions(['batches.view']);
        $amina = Enrollment::factory()->forBatch($this->batch)->create(['student_id' => Student::factory()->create(['name' => 'Amina Khatun'])->id]);
        $bashir = Enrollment::factory()->forBatch($this->batch)->create(['student_id' => Student::factory()->create(['name' => 'Bashir Ahmed'])->id]);
        Enrollment::factory()->forBatch($this->batch)->cancelled()->create();

        StudentAttendance::factory()->forEnrollment($amina)->present()->create(['attendance_date' => '2026-11-01']);
        StudentAttendance::factory()->forEnrollment($amina)->late()->create(['attendance_date' => '2026-11-02']);
        StudentAttendance::factory()->forEnrollment($amina)->absent()->create(['attendance_date' => '2026-11-03']);

        $response = $this->assertApiSuccess($this->getJson("/api/v1/batches/{$this->batch->id}/students"));

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.capacity', 3)
            ->assertJsonPath('meta.active_enrollments_count', 2)
            ->assertJsonPath('meta.available_seats', 1)
            ->assertJsonPath('data.0.enrollment_id', $amina->id)
            ->assertJsonPath('data.0.enrollment_no', $amina->enrollment_no)
            ->assertJsonPath('data.0.student.name', 'Amina Khatun')
            ->assertJsonPath('data.0.attendance.present', 1)
            ->assertJsonPath('data.0.attendance.late', 1)
            ->assertJsonPath('data.0.attendance.absent', 1)
            ->assertJsonPath('data.0.attendance.marked', 3)
            ->assertJsonPath('data.0.attendance.percentage', 66.67)
            ->assertJsonPath('data.1.enrollment_id', $bashir->id)
            ->assertJsonPath('data.1.attendance.marked', 0)
            ->assertJsonPath('data.1.attendance.percentage', null);

        $this->actingAsUserWithPermissions(['students.view']);
        $this->assertApiError($this->getJson("/api/v1/batches/{$this->batch->id}/students"), 403);
    }

    public function test_enrollments_are_assigned_with_the_batch_instructor(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $unassigned = Enrollment::factory()->create(['course_id' => $this->course->id]);
        $tutor = Employee::factory()->instructor()->create();
        $otherBatch = Batch::factory()->running()->create(['course_id' => $this->course->id]);
        $moving = Enrollment::factory()->forBatch($otherBatch)->create();
        $withTutor = Enrollment::factory()->forBatch($otherBatch)->create(['instructor_id' => $tutor->id]);
        $this->assertSame($otherBatch->instructor_id, $moving->instructor_id);

        $response = $this->postJson("/api/v1/batches/{$this->batch->id}/students", [
            'enrollment_ids' => [$unassigned->id, $withTutor->id, $moving->id],
        ]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', '3 students assigned to the batch.')
            ->assertJsonPath('meta.assigned', 3)
            ->assertJsonPath('meta.already_assigned', 0)
            ->assertJsonPath('meta.available_seats', 0)
            ->assertJsonCount(3, 'data');

        $this->assertSame($this->batch->id, $unassigned->fresh()->batch_id);
        $this->assertSame($this->batch->instructor_id, $unassigned->fresh()->instructor_id);
        // The instructor inherited from the previous batch follows the student; a personal tutor is kept.
        $this->assertSame($this->batch->id, $moving->fresh()->batch_id);
        $this->assertSame($this->batch->instructor_id, $moving->fresh()->instructor_id);
        $this->assertSame($this->batch->id, $withTutor->fresh()->batch_id);
        $this->assertSame($tutor->id, $withTutor->fresh()->instructor_id);

        $log = AuditLog::where('event', 'batch.students_assigned')->where('auditable_id', $this->batch->id)->sole();
        $this->assertEquals([$moving->id => $otherBatch->id, $withTutor->id => $otherBatch->id], $log->meta['moved_from_batches']);

        $this->assertApiSuccess($this->postJson("/api/v1/batches/{$this->batch->id}/students", ['enrollment_ids' => [$unassigned->id]]))
            ->assertJsonPath('message', 'The selected enrollments are already assigned to this batch.')
            ->assertJsonPath('meta.already_assigned', 1);
    }

    public function test_capacity_is_enforced(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        Enrollment::factory()->count(2)->forBatch($this->batch)->create();
        $candidates = Enrollment::factory()->count(2)->create(['course_id' => $this->course->id]);

        $this->assertApiError($this->postJson("/api/v1/batches/{$this->batch->id}/students", ['enrollment_ids' => $candidates->modelKeys()]), 422)
            ->assertJsonPath('code', 'batch_full')
            ->assertJsonPath('message', 'This batch has only 1 seat(s) left; 2 enrollment(s) were selected.');

        $this->assertSame(0, Enrollment::whereKey($candidates->modelKeys())->whereNotNull('batch_id')->count());
    }

    public function test_only_active_enrollments_of_the_same_course_can_be_assigned(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $otherCourse = Enrollment::factory()->create();
        $cancelled = Enrollment::factory()->cancelled()->create(['course_id' => $this->course->id]);
        $pending = Enrollment::factory()->pendingApproval()->create(['course_id' => $this->course->id]);

        $response = $this->postJson("/api/v1/batches/{$this->batch->id}/students", [
            'enrollment_ids' => [$otherCourse->id, $cancelled->id, $pending->id],
        ]);

        $this->assertApiError($response, 422)
            ->assertJsonPath('code', 'invalid_enrollments')
            ->assertJsonPath('errors', [
                'enrollment_ids.0' => ["Enrollment {$otherCourse->enrollment_no} is for a different course."],
                'enrollment_ids.1' => ["Enrollment {$cancelled->enrollment_no} is Cancelled; only active enrollments can be assigned."],
                'enrollment_ids.2' => ["Enrollment {$pending->enrollment_no} is Pending Approval; only active enrollments can be assigned."],
            ]);
    }

    public function test_closed_batches_do_not_accept_students(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $completed = Batch::factory()->completed()->create(['course_id' => $this->course->id]);
        $enrollment = Enrollment::factory()->create(['course_id' => $this->course->id]);

        $this->assertApiError($this->postJson("/api/v1/batches/{$completed->id}/students", ['enrollment_ids' => [$enrollment->id]]), 409)
            ->assertJsonPath('code', 'batch_closed');
    }

    public function test_assignment_validation_and_permission(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);

        $this->assertApiError($this->postJson("/api/v1/batches/{$this->batch->id}/students", ['enrollment_ids' => []]), 422)
            ->assertJsonValidationErrors(['enrollment_ids']);
        $missing = $this->assertApiError($this->postJson("/api/v1/batches/{$this->batch->id}/students", ['enrollment_ids' => [999999]]), 422);
        $this->assertSame(['The selected enrollment does not exist.'], $missing->json('errors')['enrollment_ids.0']);

        $this->actingAsUserWithPermissions(['batches.view']);
        $enrollment = Enrollment::factory()->create(['course_id' => $this->course->id]);
        $this->assertApiError($this->postJson("/api/v1/batches/{$this->batch->id}/students", ['enrollment_ids' => [$enrollment->id]]), 403);
    }

    public function test_student_can_be_removed_from_the_batch(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $enrollment = Enrollment::factory()->forBatch($this->batch)->create();
        StudentAttendance::factory()->forEnrollment($enrollment)->present()->create(['attendance_date' => '2026-11-05']);
        $elsewhere = Enrollment::factory()->create(['course_id' => $this->course->id]);

        $this->assertApiSuccess($this->deleteJson("/api/v1/batches/{$this->batch->id}/students/{$enrollment->id}"))
            ->assertJsonPath('message', 'Student removed from the batch.');
        $this->assertNull($enrollment->fresh()->batch_id);
        $this->assertSame(1, StudentAttendance::where('enrollment_id', $enrollment->id)->count());
        $this->assertSame(1, AuditLog::where('event', 'batch.student_unassigned')->where('auditable_id', $this->batch->id)->count());

        $this->assertApiError($this->deleteJson("/api/v1/batches/{$this->batch->id}/students/{$elsewhere->id}"), 404)
            ->assertJsonPath('code', 'not_in_batch');
    }

    public function test_students_cannot_be_removed_from_completed_batches(): void
    {
        $completed = Batch::factory()->completed()->create(['course_id' => $this->course->id]);
        $enrollment = Enrollment::factory()->forBatch($completed)->create();

        $this->actingAsUserWithPermissions(['batches.view']);
        $this->assertApiError($this->deleteJson("/api/v1/batches/{$completed->id}/students/{$enrollment->id}"), 403);

        $this->actingAsUserWithPermissions(['batches.edit']);
        $this->assertApiError($this->deleteJson("/api/v1/batches/{$completed->id}/students/{$enrollment->id}"), 409)
            ->assertJsonPath('code', 'batch_completed');
        $this->assertSame($completed->id, $enrollment->fresh()->batch_id);
    }
}
