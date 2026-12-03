<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\StudentAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Employee $instructor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->active()->create(['code' => 'WEB-1001', 'name' => 'Laravel & PHP Web Application Development']);
        $this->instructor = Employee::factory()->instructor()->create(['name' => 'Arif Rahman']);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Morning Batch',
            'course_id' => $this->course->id,
            'instructor_id' => $this->instructor->id,
            'start_date' => '2027-01-02',
            'end_date' => '2027-06-30',
            'class_days' => ['mon', 'sat', 'wed'],
            'start_time' => '09:00',
            'end_time' => '11:00',
            'room' => 'Lab 1',
            'capacity' => 25,
        ], $overrides);
    }

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/batches'), 401);
        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload()), 401);
    }

    public function test_batch_is_created_with_an_auto_generated_code(): void
    {
        $this->actingAsUserWithPermissions(['batches.create']);

        $response = $this->postJson('/api/v1/batches', $this->payload());

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Batch created successfully.')
            ->assertJsonPath('data.code', 'WEB-1001-B01')
            ->assertJsonPath('data.status', 'upcoming')
            ->assertJsonPath('data.class_days', ['sat', 'mon', 'wed'])
            ->assertJsonPath('data.start_time', '09:00')
            ->assertJsonPath('data.end_time', '11:00')
            ->assertJsonPath('data.capacity', 25)
            ->assertJsonPath('data.active_enrollments_count', 0)
            ->assertJsonPath('data.available_seats', 25)
            ->assertJsonPath('data.course.code', 'WEB-1001')
            ->assertJsonPath('data.instructor.name', 'Arif Rahman')
            ->assertJsonPath('data.allowed_transitions.0.value', 'running');

        $this->postJson('/api/v1/batches', $this->payload(['name' => 'Evening Batch']))->assertJsonPath('data.code', 'WEB-1001-B02');

        Batch::where('code', 'WEB-1001-B02')->sole()->delete();
        $this->postJson('/api/v1/batches', $this->payload(['name' => 'Weekend Batch', 'code' => 'web-1001-b07']))->assertJsonPath('data.code', 'WEB-1001-B07');
        $this->postJson('/api/v1/batches', $this->payload(['name' => 'Night Batch', 'code' => null]))->assertJsonPath('data.code', 'WEB-1001-B08');

        $this->assertSame('09:00:00', Batch::where('code', 'WEB-1001-B01')->value('start_time'));
        $this->assertSame(1, AuditLog::where('event', 'created')->where('auditable_type', Batch::class)->where('auditable_id', $response->json('data.id'))->count());
    }

    public function test_store_validation(): void
    {
        $this->actingAsUserWithPermissions(['batches.create']);
        Batch::factory()->create(['code' => 'TAKEN-1']);

        $this->assertApiError($this->postJson('/api/v1/batches', [
            'code' => 'taken-1',
            'name' => '',
            'course_id' => 999,
            'class_days' => ['monday', 'sat', 'sat'],
            'start_time' => '9am',
            'capacity' => 0,
            'status' => 'completed',
        ]), 422)->assertJsonValidationErrors(['code', 'name', 'course_id', 'class_days.0', 'class_days.1', 'start_time', 'capacity', 'status']);

        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload(['end_date' => '2026-12-31'])), 422)
            ->assertJsonPath('errors.end_date.0', 'The end date must be on or after the start date.');
        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload(['end_time' => '09:00'])), 422)
            ->assertJsonPath('errors.end_time.0', 'The end time must be after the start time.');
        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload(['end_time' => null])), 422)
            ->assertJsonValidationErrors(['end_time']);
    }

    public function test_course_must_be_active_and_instructor_an_active_instructor(): void
    {
        $this->actingAsUserWithPermissions(['batches.create']);
        $draft = Course::factory()->draft()->create();
        $clerk = Employee::factory()->create();
        $resigned = Employee::factory()->instructor()->resigned()->create();

        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload(['course_id' => $draft->id])), 422)
            ->assertJsonPath('code', 'course_not_active');
        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload(['instructor_id' => $clerk->id])), 422)
            ->assertJsonPath('code', 'invalid_instructor');
        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload(['instructor_id' => $resigned->id])), 422)
            ->assertJsonValidationErrors(['instructor_id']);

        $this->postJson('/api/v1/batches', $this->payload(['instructor_id' => null, 'status' => 'running']))
            ->assertCreated()
            ->assertJsonPath('data.instructor', null)
            ->assertJsonPath('data.status', 'running');
    }

    public function test_store_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['batches.view']);

        $this->assertApiError($this->postJson('/api/v1/batches', $this->payload()), 403);
    }

    public function test_index_filters_search_and_seats(): void
    {
        $this->actingAsUserWithPermissions(['batches.view']);
        $full = Batch::factory()->running()->full(2)->create(['course_id' => $this->course->id, 'instructor_id' => $this->instructor->id, 'code' => 'WEB-1001-B01']);
        $other = Course::factory()->create(['name' => 'Graphic Design Masterclass']);
        Batch::factory()->create(['course_id' => $other->id, 'code' => 'GD-2001-B01', 'start_date' => '2027-03-01', 'capacity' => 10]);
        Batch::factory()->completed()->create(['course_id' => $other->id, 'code' => 'GD-2001-B00']);

        $this->assertApiSuccess($this->getJson("/api/v1/batches?filter[course_id]={$this->course->id}"))
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $full->id)
            ->assertJsonPath('data.0.active_enrollments_count', 2)
            ->assertJsonPath('data.0.available_seats', 0);

        $this->getJson('/api/v1/batches?filter[status]=completed')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'GD-2001-B00');
        $this->getJson("/api/v1/batches?filter[instructor_id]={$this->instructor->id}")->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/batches?filter[date_from]=2027-02-01&filter[date_to]=2027-03-31')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'GD-2001-B01');
        $this->getJson('/api/v1/batches?search=graphic')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/batches?sort=-active_enrollments_count')->assertJsonPath('data.0.id', $full->id);

        $this->assertApiError($this->getJson('/api/v1/batches?filter[status]=archived'), 422);
        $this->assertApiError($this->getJson('/api/v1/batches?sort=notes'), 400);

        $this->actingAsUserWithPermissions(['courses.view']);
        $this->assertApiError($this->getJson('/api/v1/batches'), 403);
    }

    public function test_show_includes_permission_hints(): void
    {
        $user = $this->actingAsUserWithPermissions(['batches.view', 'attendance.view', 'attendance.create']);
        $this->instructor->update(['user_id' => $user->id]);
        $batch = Batch::factory()->running()->create(['course_id' => $this->course->id, 'instructor_id' => $this->instructor->id]);

        $this->assertApiSuccess($this->getJson("/api/v1/batches/{$batch->id}"))
            ->assertJsonPath('data.can.edit', false)
            ->assertJsonPath('data.can.view_attendance', true)
            ->assertJsonPath('data.can.take_attendance', true)
            ->assertJsonPath('data.allowed_transitions', [['value' => 'completed', 'label' => 'Completed'], ['value' => 'cancelled', 'label' => 'Cancelled']]);
    }

    public function test_options_exclude_closed_batches_and_show_seats(): void
    {
        $this->actingAsUserWithPermissions(['enrollments.create']);
        $open = Batch::factory()->create(['course_id' => $this->course->id, 'code' => 'WEB-1001-B01', 'name' => 'Morning', 'capacity' => 3]);
        Enrollment::factory()->forBatch($open)->create();
        Batch::factory()->completed()->create(['course_id' => $this->course->id]);
        Batch::factory()->cancelled()->create(['course_id' => $this->course->id]);
        Batch::factory()->running()->create();

        $this->assertApiSuccess($this->getJson("/api/v1/batches/options?course_id={$this->course->id}"))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.label', 'WEB-1001-B01 · Morning (2 seats left)')
            ->assertJsonPath('data.0.available_seats', 2);

        $this->getJson('/api/v1/batches/options')->assertJsonCount(2, 'data');

        $this->actingAsUserWithPermissions(['courses.view']);
        $this->assertApiError($this->getJson('/api/v1/batches/options'), 403);
    }

    public function test_attendance_options_are_scoped_to_the_instructors_own_batches(): void
    {
        $user = $this->actingAsRole('Instructor');
        $this->instructor->update(['user_id' => $user->id]);
        $mine = Batch::factory()->running()->create(['instructor_id' => $this->instructor->id]);
        $finished = Batch::factory()->completed()->create(['instructor_id' => $this->instructor->id]);
        Batch::factory()->upcoming()->create(['instructor_id' => $this->instructor->id]);
        Batch::factory()->running()->create();

        $ids = collect($this->getJson('/api/v1/batches/options?for_attendance=1')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$mine->id, $finished->id])->sort()->values()->all(), $ids);

        $this->actingAsRole('Course Coordinator');
        $this->getJson('/api/v1/batches/options?for_attendance=1')->assertJsonCount(3, 'data');
    }

    public function test_update_rules(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $batch = Batch::factory()->running()->create(['course_id' => $this->course->id, 'instructor_id' => $this->instructor->id, 'capacity' => 5]);
        Enrollment::factory()->count(3)->forBatch($batch)->create();

        $this->assertApiError($this->patchJson("/api/v1/batches/{$batch->id}", ['capacity' => 2]), 422)
            ->assertJsonPath('code', 'capacity_below_enrollments')
            ->assertJsonPath('errors.capacity.0', 'The capacity must be at least 3.');

        $otherCourse = Course::factory()->create();
        $this->assertApiError($this->patchJson("/api/v1/batches/{$batch->id}", ['course_id' => $otherCourse->id]), 409)
            ->assertJsonPath('code', 'batch_in_use');

        $this->assertApiError($this->patchJson("/api/v1/batches/{$batch->id}", ['end_date' => $batch->start_date->subDay()->toDateString()]), 422)
            ->assertJsonValidationErrors(['end_date']);
        $this->assertApiError($this->patchJson("/api/v1/batches/{$batch->id}", ['end_time' => '08:00']), 422)
            ->assertJsonValidationErrors(['end_time']);
        $this->assertApiError($this->patchJson("/api/v1/batches/{$batch->id}", ['code' => null]), 422)
            ->assertJsonValidationErrors(['code']);

        $this->assertApiSuccess($this->patchJson("/api/v1/batches/{$batch->id}", ['capacity' => 3, 'room' => 'Lab 9', 'status' => 'completed']))
            ->assertJsonPath('data.capacity', 3)
            ->assertJsonPath('data.room', 'Lab 9')
            ->assertJsonPath('data.status', 'running')
            ->assertJsonPath('data.available_seats', 0);
    }

    public function test_changing_the_instructor_updates_enrollments_that_followed_the_batch(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $batch = Batch::factory()->running()->create(['course_id' => $this->course->id, 'instructor_id' => $this->instructor->id]);
        $following = Enrollment::factory()->forBatch($batch)->create();
        $personal = Employee::factory()->instructor()->create();
        $ownInstructor = Enrollment::factory()->forBatch($batch)->create(['instructor_id' => $personal->id]);
        $newInstructor = Employee::factory()->instructor()->create();

        $this->assertApiSuccess($this->patchJson("/api/v1/batches/{$batch->id}", ['instructor_id' => $newInstructor->id]))
            ->assertJsonPath('data.instructor.id', $newInstructor->id);

        $this->assertSame($newInstructor->id, $following->fresh()->instructor_id);
        $this->assertSame($personal->id, $ownInstructor->fresh()->instructor_id);

        $clerk = Employee::factory()->create();
        $this->assertApiError($this->patchJson("/api/v1/batches/{$batch->id}", ['instructor_id' => $clerk->id]), 422)
            ->assertJsonPath('code', 'invalid_instructor');
    }

    public function test_update_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['batches.view', 'batches.create']);
        $batch = Batch::factory()->create();

        $this->assertApiError($this->patchJson("/api/v1/batches/{$batch->id}", ['room' => 'X']), 403);
    }

    public function test_status_lifecycle(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $batch = Batch::factory()->create(['course_id' => $this->course->id]);

        $this->assertApiSuccess($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'running']))
            ->assertJsonPath('message', 'Batch marked as Running.')
            ->assertJsonPath('data.status', 'running');
        $this->assertApiError($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'upcoming']), 409)
            ->assertJsonPath('code', 'invalid_status_transition');
        $this->assertApiError($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'running']), 409);
        $this->assertApiSuccess($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'completed']))
            ->assertJsonPath('data.allowed_transitions', []);
        $this->assertApiError($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'cancelled']), 409)
            ->assertJsonPath('message', 'A Completed batch cannot be marked as Cancelled. Its status can no longer change.');

        $log = AuditLog::where('event', 'batch.status_changed')->where('auditable_id', $batch->id)->orderBy('id')->get();
        $this->assertCount(2, $log);
        $this->assertSame(['status' => 'upcoming'], $log[0]->old_values);
        $this->assertSame(['status' => 'running'], $log[0]->new_values);
        $this->assertSame(['status' => 'completed'], $log[1]->new_values);

        $this->assertApiError($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'paused']), 422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_cancelling_requires_no_active_enrollments(): void
    {
        $this->actingAsUserWithPermissions(['batches.edit']);
        $batch = Batch::factory()->running()->create();
        $enrollment = Enrollment::factory()->forBatch($batch)->create();
        $upcoming = Batch::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'cancelled']), 409)
            ->assertJsonPath('code', 'batch_has_active_enrollments');

        $enrollment->update(['status' => 'cancelled']);
        $this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/v1/batches/{$upcoming->id}/status", ['status' => 'cancelled'])->assertOk();
    }

    public function test_status_change_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['batches.view']);
        $batch = Batch::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/batches/{$batch->id}/status", ['status' => 'running']), 403);
    }

    public function test_delete_is_refused_with_enrollments_or_attendance(): void
    {
        $this->actingAsUserWithPermissions(['batches.delete']);
        $withEnrollment = Batch::factory()->create();
        Enrollment::factory()->forBatch($withEnrollment)->cancelled()->create();
        $withAttendance = StudentAttendance::factory()->create()->batch;
        $withAttendance->enrollments()->update(['batch_id' => null]);
        $empty = Batch::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/batches/{$withEnrollment->id}"), 409)->assertJsonPath('code', 'batch_in_use');
        $this->assertApiError($this->deleteJson("/api/v1/batches/{$withAttendance->id}"), 409)
            ->assertJsonPath('message', 'This batch cannot be deleted because it has 1 attendance record(s). Cancel it instead.');

        $this->assertApiSuccess($this->deleteJson("/api/v1/batches/{$empty->id}"))->assertJsonPath('message', 'Batch deleted.');
        $this->assertSoftDeleted($empty);

        $this->actingAsUserWithPermissions(['batches.edit']);
        $this->assertApiError($this->deleteJson("/api/v1/batches/{$withEnrollment->id}"), 403);
    }
}
