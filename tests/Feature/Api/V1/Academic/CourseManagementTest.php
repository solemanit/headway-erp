<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Services\Academic\CourseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseManagementTest extends TestCase
{
    use RefreshDatabase;

    private CourseCategory $category;

    private Employee $instructor;

    private Employee $coordinator;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->category = CourseCategory::factory()->create();
        $this->instructor = Employee::factory()->instructor()->create();
        $this->coordinator = Employee::factory()->create();
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'code' => ' web-101 ',
            'name' => 'Professional  Web Development',
            'course_category_id' => $this->category->id,
            'description' => 'MERN stack with live projects.',
            'duration' => 6,
            'duration_unit' => 'months',
            'regular_fee' => '30000.5',
            'is_discount_eligible' => true,
            'start_date' => '2027-01-10',
            'end_date' => '2027-06-30',
            'coordinator_id' => $this->coordinator->id,
            'instructor_id' => $this->instructor->id,
        ], $overrides);
    }

    public function test_guests_are_rejected(): void
    {
        $course = Course::factory()->create();

        $this->assertApiError($this->postJson('/api/v1/courses', $this->payload()), 401);
        $this->assertApiError($this->getJson("/api/v1/courses/{$course->id}"), 401);
        $this->assertApiError($this->putJson("/api/v1/courses/{$course->id}", $this->payload()), 401);
        $this->assertApiError($this->deleteJson("/api/v1/courses/{$course->id}"), 401);
    }

    public function test_course_can_be_created(): void
    {
        $this->actingAsRole('Course Coordinator');

        $response = $this->postJson('/api/v1/courses', $this->payload());

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Course created successfully.')
            ->assertJsonPath('data.code', 'WEB-101')
            ->assertJsonPath('data.name', 'Professional Web Development')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.status_label', 'Draft')
            ->assertJsonPath('data.regular_fee', '30000.50')
            ->assertJsonPath('data.duration', 6)
            ->assertJsonPath('data.duration_unit', 'months')
            ->assertJsonPath('data.duration_label', '6 Months')
            ->assertJsonPath('data.is_discount_eligible', true)
            ->assertJsonPath('data.start_date', '2027-01-10')
            ->assertJsonPath('data.end_date', '2027-06-30')
            ->assertJsonPath('data.category.id', $this->category->id)
            ->assertJsonPath('data.instructor', [
                'id' => $this->instructor->id, 'employee_code' => $this->instructor->employee_code, 'name' => $this->instructor->name,
            ])
            ->assertJsonPath('data.coordinator.id', $this->coordinator->id)
            ->assertJsonPath('data.thumbnail_url', null)
            ->assertJsonPath('data.enrollments_count', 0)
            ->assertJsonPath('data.active_enrollments_count', 0)
            ->assertJsonPath('data.batches_count', 0)
            ->assertJsonPath('data.documents_count', 0)
            ->assertJsonPath('data.modules', [])
            ->assertJsonPath('data.can.edit', true)
            ->assertJsonPath('data.can.delete', false)
            ->assertJsonPath('data.can.activate', true)
            ->assertJsonPath('data.can.deactivate', false);

        $course = Course::where('code', 'WEB-101')->sole();
        $this->assertSame('30000.50', $course->regular_fee);
        $this->assertNotNull($course->created_by);
        $this->assertSame(1, AuditLog::where('event', 'created')->where('auditable_type', $course->getMorphClass())->where('auditable_id', $course->id)->count());
    }

    public function test_course_can_be_created_active_with_a_thumbnail_via_multipart(): void
    {
        $this->actingAsRole('Administrator');

        $response = $this->post('/api/v1/courses', $this->payload([
            'status' => 'active',
            'is_discount_eligible' => 'false',
            'course_category_id' => '',
            'thumbnail' => UploadedFile::fake()->image('cover.png', 640, 360),
        ]), ['Accept' => 'application/json']);

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.is_discount_eligible', false)
            ->assertJsonPath('data.course_category_id', null)
            ->assertJsonPath('data.category', null);

        $course = Course::where('code', 'WEB-101')->sole();
        $this->assertStringStartsWith(CourseService::THUMBNAIL_DIRECTORY.'/', (string) $course->thumbnail_path);
        Storage::disk('public')->assertExists($course->thumbnail_path);
        $response->assertJsonPath('data.thumbnail_url', Storage::disk('public')->url($course->thumbnail_path));
        $this->assertArrayNotHasKey('thumbnail_path', $response->json('data'));
    }

    public function test_store_validation(): void
    {
        $this->actingAsRole('Administrator');
        Course::factory()->create(['code' => 'TAKEN-1']);
        Course::factory()->create(['code' => 'GONE-1'])->delete();
        $notInstructor = Employee::factory()->create();
        $resigned = Employee::factory()->resigned()->create();

        $this->assertApiError($this->postJson('/api/v1/courses', [
            'code' => 'bad code!',
            'name' => '',
            'duration' => 0,
            'duration_unit' => 'years',
            'regular_fee' => '100.555',
            'start_date' => '2027-02-01',
            'end_date' => '2027-01-31',
            'course_category_id' => 999999,
            'status' => 'archived',
            'is_discount_eligible' => 'perhaps',
        ]), 422)->assertJsonValidationErrors([
            'code', 'name', 'duration', 'duration_unit', 'regular_fee', 'end_date', 'course_category_id', 'status', 'is_discount_eligible',
        ]);

        $response = $this->postJson('/api/v1/courses', $this->payload([
            'code' => 'taken-1',
            'instructor_id' => $notInstructor->id,
            'coordinator_id' => $resigned->id,
            'regular_fee' => '-1',
        ]));
        $this->assertApiError($response, 422)->assertJsonValidationErrors(['code', 'instructor_id', 'coordinator_id', 'regular_fee']);
        $this->assertSame('This course code is already in use.', $response->json('errors.code.0'));
        $this->assertSame('The instructor must be an active employee marked as an instructor.', $response->json('errors.instructor_id.0'));
        $this->assertSame('The coordinator must be an active employee.', $response->json('errors.coordinator_id.0'));

        $this->assertApiError($this->postJson('/api/v1/courses', $this->payload(['code' => 'GONE-1'])), 422)
            ->assertJsonValidationErrors('code');

        $this->assertApiError($this->post('/api/v1/courses', $this->payload([
            'thumbnail' => UploadedFile::fake()->create('cover.pdf', 20, 'application/pdf'),
        ]), ['Accept' => 'application/json']), 422)->assertJsonValidationErrors('thumbnail');

        $this->assertSame(0, Course::where('code', 'WEB-101')->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_store_requires_courses_create(): void
    {
        $this->actingAsRole('Instructor');

        $this->assertApiError($this->postJson('/api/v1/courses', $this->payload()), 403);
    }

    public function test_show_returns_relations_ordered_modules_and_counts(): void
    {
        $this->actingAsRole('Employee');
        $course = Course::factory()->withStaff()->create(['regular_fee' => '12000.00', 'duration' => 1, 'duration_unit' => 'months']);
        $second = CourseModule::factory()->for($course)->create(['title' => 'Second', 'sort_order' => 2]);
        $first = CourseModule::factory()->for($course)->create(['title' => 'First', 'sort_order' => 1]);
        CourseDocument::factory()->forModule($first)->count(2)->create();
        Enrollment::factory()->for($course)->create();
        Enrollment::factory()->for($course)->cancelled()->create();
        Batch::factory()->for($course)->create();

        $this->assertApiSuccess($this->getJson("/api/v1/courses/{$course->id}"))
            ->assertJsonPath('data.id', $course->id)
            ->assertJsonPath('data.duration_label', '1 Month')
            ->assertJsonPath('data.regular_fee', '12000.00')
            ->assertJsonPath('data.instructor.id', $course->instructor_id)
            ->assertJsonPath('data.coordinator.id', $course->coordinator_id)
            ->assertJsonPath('data.category.id', $course->course_category_id)
            ->assertJsonPath('data.modules.0.id', $first->id)
            ->assertJsonPath('data.modules.0.documents_count', 2)
            ->assertJsonPath('data.modules.1.id', $second->id)
            ->assertJsonPath('data.modules_count', 2)
            ->assertJsonPath('data.enrollments_count', 2)
            ->assertJsonPath('data.active_enrollments_count', 1)
            ->assertJsonPath('data.batches_count', 1)
            ->assertJsonPath('data.documents_count', 2)
            ->assertJsonPath('data.can', [
                'edit' => false, 'delete' => false, 'duplicate' => false, 'activate' => false,
                'deactivate' => false, 'archive' => false, 'upload_documents' => false,
            ]);

        $this->assertApiError($this->getJson('/api/v1/courses/999999'), 404);
    }

    public function test_course_can_be_updated(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        $course = Course::factory()->active()->create(['code' => 'OLD-1', 'regular_fee' => '10000.00']);
        $newInstructor = Employee::factory()->instructor()->create();

        $response = $this->putJson("/api/v1/courses/{$course->id}", $this->payload([
            'code' => 'new-1',
            'regular_fee' => '12500',
            'instructor_id' => $newInstructor->id,
            'status' => 'archived',
        ]));

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Course updated successfully.')
            ->assertJsonPath('data.code', 'NEW-1')
            ->assertJsonPath('data.regular_fee', '12500.00')
            ->assertJsonPath('data.instructor.id', $newInstructor->id)
            ->assertJsonPath('data.status', 'active');

        $audit = AuditLog::where('event', 'updated')->where('auditable_type', $course->getMorphClass())->where('auditable_id', $course->id)->sole();
        $this->assertSame('OLD-1', $audit->old_values['code']);
        $this->assertSame('10000.00', $audit->old_values['regular_fee']);
    }

    public function test_update_accepts_an_unchanged_assignment_of_an_employee_who_has_left(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        $course = Course::factory()->withStaff()->create();
        $course->instructor->update(['employment_status' => 'resigned']);
        $course->coordinator->update(['employment_status' => 'terminated']);

        $this->putJson("/api/v1/courses/{$course->id}", $this->payload([
            'code' => $course->code,
            'instructor_id' => $course->instructor_id,
            'coordinator_id' => $course->coordinator_id,
        ]))->assertOk();

        $other = Employee::factory()->instructor()->resigned()->create();
        $this->assertApiError($this->putJson("/api/v1/courses/{$course->id}", $this->payload([
            'code' => $course->code,
            'instructor_id' => $other->id,
        ])), 422)->assertJsonValidationErrors('instructor_id');
    }

    public function test_update_keeps_its_own_code_and_discount_flag_when_omitted(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        $course = Course::factory()->notDiscountEligible()->create(['code' => 'KEEP-1']);
        Course::factory()->create(['code' => 'OTHER-1']);

        $payload = $this->payload(['code' => 'keep-1']);
        unset($payload['is_discount_eligible']);

        $this->putJson("/api/v1/courses/{$course->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.code', 'KEEP-1')
            ->assertJsonPath('data.is_discount_eligible', false);

        $this->assertApiError($this->putJson("/api/v1/courses/{$course->id}", $this->payload(['code' => 'OTHER-1'])), 422)
            ->assertJsonValidationErrors('code');
    }

    public function test_thumbnail_is_replaced_and_the_old_file_deleted(): void
    {
        $this->actingAsRole('Administrator');
        Storage::disk('public')->put('courses/thumbnails/old.png', 'old-image');
        $course = Course::factory()->create(['thumbnail_path' => 'courses/thumbnails/old.png']);

        $response = $this->post("/api/v1/courses/{$course->id}", $this->payload([
            '_method' => 'PUT',
            'code' => $course->code,
            'thumbnail' => UploadedFile::fake()->image('new.webp', 400, 300),
        ]), ['Accept' => 'application/json']);

        $this->assertApiSuccess($response);
        $course->refresh();
        $this->assertNotSame('courses/thumbnails/old.png', $course->thumbnail_path);
        $this->assertStringEndsWith('.webp', (string) $course->thumbnail_path);
        Storage::disk('public')->assertExists($course->thumbnail_path);
        Storage::disk('public')->assertMissing('courses/thumbnails/old.png');
        $response->assertJsonPath('data.thumbnail_url', Storage::disk('public')->url($course->thumbnail_path));
    }

    public function test_thumbnail_can_be_removed(): void
    {
        $this->actingAsRole('Administrator');
        Storage::disk('public')->put('courses/thumbnails/old.png', 'old-image');
        $course = Course::factory()->create(['thumbnail_path' => 'courses/thumbnails/old.png']);

        $this->post("/api/v1/courses/{$course->id}", $this->payload([
            '_method' => 'PUT',
            'code' => $course->code,
            'remove_thumbnail' => '1',
        ]), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.thumbnail_url', null);

        $this->assertNull($course->fresh()->thumbnail_path);
        Storage::disk('public')->assertMissing('courses/thumbnails/old.png');
    }

    public function test_update_without_thumbnail_keeps_the_current_file(): void
    {
        $this->actingAsRole('Administrator');
        Storage::disk('public')->put('courses/thumbnails/keep.png', 'image');
        $course = Course::factory()->create(['thumbnail_path' => 'courses/thumbnails/keep.png']);

        $this->putJson("/api/v1/courses/{$course->id}", $this->payload(['code' => $course->code]))->assertOk();

        $this->assertSame('courses/thumbnails/keep.png', $course->fresh()->thumbnail_path);
        Storage::disk('public')->assertExists('courses/thumbnails/keep.png');
    }

    public function test_update_requires_courses_edit(): void
    {
        $this->actingAsUserWithPermissions(['courses.view', 'courses.create']);
        $course = Course::factory()->create();

        $this->assertApiError($this->putJson("/api/v1/courses/{$course->id}", $this->payload(['code' => $course->code])), 403);
    }

    public function test_course_without_enrollments_is_soft_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $course = Course::factory()->create();
        CourseModule::factory()->for($course)->create();

        $this->assertApiSuccess($this->deleteJson("/api/v1/courses/{$course->id}"))
            ->assertJsonPath('message', 'Course deleted.');

        $this->assertSoftDeleted($course);
        $this->assertSame(1, AuditLog::where('event', 'soft_deleted')->where('auditable_type', $course->getMorphClass())->where('auditable_id', $course->id)->count());
        $this->assertApiError($this->getJson("/api/v1/courses/{$course->id}"), 404);
    }

    public function test_course_with_enrollments_cannot_be_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $course = Course::factory()->create();
        Enrollment::factory()->for($course)->cancelled()->create();

        $this->assertApiError($this->deleteJson("/api/v1/courses/{$course->id}"), 409)
            ->assertJsonPath('code', 'course_has_enrollments')
            ->assertJsonPath('message', 'This course has 1 enrollment and cannot be deleted. Archive the course instead.');

        $this->assertNotSoftDeleted($course);
    }

    public function test_course_with_batches_cannot_be_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $course = Course::factory()->create();
        Batch::factory()->count(2)->for($course)->create();

        $this->assertApiError($this->deleteJson("/api/v1/courses/{$course->id}"), 409)
            ->assertJsonPath('code', 'course_has_batches');

        $this->assertNotSoftDeleted($course);
    }

    public function test_delete_requires_courses_delete(): void
    {
        $this->actingAsRole('Manager');
        $course = Course::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/courses/{$course->id}"), 403);
        $this->assertNotSoftDeleted($course);
    }
}
