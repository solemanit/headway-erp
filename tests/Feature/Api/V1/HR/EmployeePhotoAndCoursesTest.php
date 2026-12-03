<?php

namespace Tests\Feature\Api\V1\HR;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeePhotoAndCoursesTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------ photo

    public function test_photo_can_be_uploaded_replaced_and_viewed(): void
    {
        Storage::fake('local');
        $this->actingAsUserWithPermissions(['employees.edit', 'employees.view']);
        $employee = Employee::factory()->create();

        $response = $this->post("/api/v1/employees/{$employee->id}/photo", [
            'photo' => UploadedFile::fake()->image('tanvir.jpg', 300, 300),
        ], ['Accept' => 'application/json']);

        $this->assertApiSuccess($response)->assertJsonPath('message', 'Photo uploaded successfully.');
        $firstPath = $employee->fresh()->photo_path;
        $this->assertStringStartsWith('employees/photos/', $firstPath);
        Storage::disk('local')->assertExists($firstPath);
        $this->assertStringContainsString("/api/v1/employees/{$employee->id}/photo?v=", (string) $response->json('data.photo_url'));
        $this->assertSame(1, AuditLog::where('event', 'employee.photo_updated')->where('auditable_id', $employee->id)->count());

        $this->post("/api/v1/employees/{$employee->id}/photo", [
            'photo' => UploadedFile::fake()->image('new.png', 200, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        $secondPath = $employee->fresh()->photo_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        $this->get("/api/v1/employees/{$employee->id}/photo")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_photo_upload_validation_and_permissions(): void
    {
        Storage::fake('local');
        $employee = Employee::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/employees/{$employee->id}/photo"), 401);

        $this->actingAsUserWithPermissions(['employees.edit']);
        $this->assertApiError($this->post("/api/v1/employees/{$employee->id}/photo", [
            'photo' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json']), 422)->assertJsonPath('errors.photo.0', 'The photo must be a JPG, PNG or WebP image.');
        $this->assertApiError($this->postJson("/api/v1/employees/{$employee->id}/photo", []), 422)->assertJsonValidationErrors(['photo']);

        $this->actingAsUserWithPermissions(['employees.view']);
        $this->assertApiError($this->post("/api/v1/employees/{$employee->id}/photo", [
            'photo' => UploadedFile::fake()->image('me.jpg'),
        ], ['Accept' => 'application/json']), 403);
    }

    public function test_viewing_a_photo_requires_permission_and_an_existing_photo(): void
    {
        Storage::fake('local');
        $employee = Employee::factory()->create();

        $this->actingAsUserWithPermissions(['employees.view']);
        $this->assertApiError($this->getJson("/api/v1/employees/{$employee->id}/photo"), 404);

        $this->actingAsUserWithPermissions(['courses.view']);
        $this->assertApiError($this->getJson("/api/v1/employees/{$employee->id}/photo"), 403);
    }

    // ---------------------------------------------------------- courses

    public function test_courses_of_an_employee_are_listed(): void
    {
        $this->actingAsUserWithPermissions(['employees.view']);
        $employee = Employee::factory()->instructor()->create();
        Course::factory()->create(['code' => 'WEB-1001', 'instructor_id' => $employee->id]);
        Course::factory()->create(['code' => 'GD-1001']);

        $this->assertApiSuccess($this->getJson("/api/v1/employees/{$employee->id}/courses"))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'WEB-1001')
            ->assertJsonPath('data.0.status', 'active');
    }

    public function test_courses_are_synced_in_one_transaction_with_audit(): void
    {
        $this->actingAsUserWithPermissions(['employees.edit', 'courses.edit']);
        $employee = Employee::factory()->instructor()->create();
        $other = Employee::factory()->instructor()->create();
        $kept = Course::factory()->create(['instructor_id' => $employee->id]);
        $dropped = Course::factory()->create(['instructor_id' => $employee->id]);
        $takenOver = Course::factory()->create(['instructor_id' => $other->id]);
        $fresh = Course::factory()->draft()->create();

        $response = $this->putJson("/api/v1/employees/{$employee->id}/courses", [
            'course_ids' => [$kept->id, $takenOver->id, $fresh->id],
        ]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Instructor courses updated successfully.')
            ->assertJsonCount(3, 'data');

        $this->assertSame($employee->id, $kept->fresh()->instructor_id);
        $this->assertSame($employee->id, $takenOver->fresh()->instructor_id);
        $this->assertSame($employee->id, $fresh->fresh()->instructor_id);
        $this->assertNull($dropped->fresh()->instructor_id);

        $log = AuditLog::where('event', 'employee.courses_updated')->where('auditable_id', $employee->id)->sole();
        $this->assertEqualsCanonicalizing([$takenOver->id, $fresh->id], $log->meta['added']);
        $this->assertSame([$dropped->id], $log->meta['removed']);
        $this->assertSame([(string) $takenOver->id => $other->id], $log->meta['reassigned_from']);

        $this->assertApiSuccess($this->putJson("/api/v1/employees/{$employee->id}/courses", ['course_ids' => []]))
            ->assertJsonCount(0, 'data');
        $this->assertSame(0, Course::where('instructor_id', $employee->id)->count());
    }

    public function test_course_assignment_requires_an_active_instructor_and_valid_courses(): void
    {
        $this->actingAsUserWithPermissions(['employees.edit', 'courses.edit']);
        $notInstructor = Employee::factory()->create();
        $resigned = Employee::factory()->instructor()->resigned()->create();
        $instructor = Employee::factory()->instructor()->create();
        $course = Course::factory()->create();
        $archived = Course::factory()->archived()->create();

        $this->assertApiError($this->putJson("/api/v1/employees/{$notInstructor->id}/courses", ['course_ids' => [$course->id]]), 422)
            ->assertJsonPath('code', 'not_an_active_instructor');
        $this->assertApiError($this->putJson("/api/v1/employees/{$resigned->id}/courses", ['course_ids' => [$course->id]]), 422);
        $this->assertApiError($this->putJson("/api/v1/employees/{$instructor->id}/courses", ['course_ids' => [$archived->id]]), 422)
            ->assertJsonPath('errors', ['course_ids.0' => ["The course {$archived->code} is archived and cannot be assigned."]]);
        $this->assertApiError($this->putJson("/api/v1/employees/{$instructor->id}/courses", ['course_ids' => [999999, $course->id, $course->id]]), 422)
            ->assertJsonValidationErrors(['course_ids.0', 'course_ids.1']);
        $this->assertApiError($this->putJson("/api/v1/employees/{$instructor->id}/courses", []), 422)
            ->assertJsonValidationErrors(['course_ids']);

        $this->assertNull($course->fresh()->instructor_id);
    }

    public function test_course_assignment_requires_both_permissions(): void
    {
        $employee = Employee::factory()->instructor()->create();
        $course = Course::factory()->create();

        $this->actingAsUserWithPermissions(['employees.edit']);
        $this->assertApiError($this->putJson("/api/v1/employees/{$employee->id}/courses", ['course_ids' => [$course->id]]), 403);

        $this->actingAsUserWithPermissions(['courses.edit']);
        $this->assertApiError($this->putJson("/api/v1/employees/{$employee->id}/courses", ['course_ids' => [$course->id]]), 403);

        $this->actingAsUserWithPermissions(['courses.view']);
        $this->assertApiError($this->getJson("/api/v1/employees/{$employee->id}/courses"), 403);
    }
}
