<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Enums\CourseStatus;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseActionsTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------------------------ duplicate

    public function test_course_is_duplicated_with_modules_and_thumbnail_but_without_documents_or_batches(): void
    {
        Storage::fake('public');
        $this->actingAsRole('Course Coordinator');
        Storage::disk('public')->put('courses/thumbnails/source.png', 'png-bytes');
        $course = Course::factory()->active()->withStaff()->create([
            'code' => 'WEB-101',
            'name' => 'Laravel Web Application',
            'regular_fee' => '25000.00',
            'thumbnail_path' => 'courses/thumbnails/source.png',
            'start_date' => '2027-01-10',
            'end_date' => '2027-05-31',
        ]);
        CourseModule::factory()->for($course)->create(['title' => 'Routing', 'sort_order' => 2, 'duration_hours' => '6.50']);
        CourseModule::factory()->for($course)->create(['title' => 'Setup', 'sort_order' => 1]);
        CourseDocument::factory()->for($course)->create();
        Batch::factory()->for($course)->create();

        $response = $this->postJson("/api/v1/courses/{$course->id}/duplicate");

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Course duplicated successfully.')
            ->assertJsonPath('data.code', 'WEB-101-COPY')
            ->assertJsonPath('data.name', 'Laravel Web Application (Copy)')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.regular_fee', '25000.00')
            ->assertJsonPath('data.start_date', '2027-01-10')
            ->assertJsonPath('data.end_date', '2027-05-31')
            ->assertJsonPath('data.instructor.id', $course->instructor_id)
            ->assertJsonPath('data.coordinator.id', $course->coordinator_id)
            ->assertJsonPath('data.category.id', $course->course_category_id)
            ->assertJsonPath('data.modules.0.title', 'Setup')
            ->assertJsonPath('data.modules.0.sort_order', 1)
            ->assertJsonPath('data.modules.1.title', 'Routing')
            ->assertJsonPath('data.modules.1.sort_order', 2)
            ->assertJsonPath('data.modules.1.duration_hours', '6.50')
            ->assertJsonPath('data.documents_count', 0)
            ->assertJsonPath('data.batches_count', 0)
            ->assertJsonPath('data.enrollments_count', 0);

        $copy = Course::where('code', 'WEB-101-COPY')->sole();
        $this->assertNotSame($course->thumbnail_path, $copy->thumbnail_path);
        Storage::disk('public')->assertExists($copy->thumbnail_path);
        Storage::disk('public')->assertExists('courses/thumbnails/source.png');
        $this->assertSame('png-bytes', Storage::disk('public')->get($copy->thumbnail_path));
        $this->assertSame(2, $course->modules()->count());

        $audit = AuditLog::where('event', 'course.duplicated')->sole();
        $this->assertSame($copy->id, $audit->auditable_id);
        $this->assertSame(['source_course_id' => $course->id, 'source_code' => 'WEB-101', 'modules_copied' => 2], $audit->meta);

        $this->postJson("/api/v1/courses/{$course->id}/duplicate")->assertCreated()->assertJsonPath('data.code', 'WEB-101-COPY-2');
        $this->postJson("/api/v1/courses/{$course->id}/duplicate")->assertCreated()->assertJsonPath('data.code', 'WEB-101-COPY-3');
    }

    public function test_duplicate_codes_skip_soft_deleted_courses_and_fit_the_column(): void
    {
        $this->actingAsRole('Administrator');
        $course = Course::factory()->create(['code' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ1234', 'name' => str_repeat('N', 200), 'thumbnail_path' => null]);
        Course::factory()->create(['code' => 'ABCDEFGHIJKLMNOPQRSTUVWXY-COPY'])->delete();

        $response = $this->postJson("/api/v1/courses/{$course->id}/duplicate")->assertCreated();

        $this->assertSame('ABCDEFGHIJKLMNOPQRSTUVW-COPY-2', $response->json('data.code'));
        $this->assertSame(200, mb_strlen($response->json('data.name')));
        $this->assertStringEndsWith(' (Copy)', $response->json('data.name'));
        $this->assertNull($response->json('data.thumbnail_url'));
    }

    public function test_duplicate_requires_courses_create(): void
    {
        $this->actingAsUserWithPermissions(['courses.view', 'courses.edit']);
        $course = Course::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/courses/{$course->id}/duplicate"), 403);
        $this->assertSame(1, Course::count());
    }

    // ------------------------------------------------------------- status actions

    public function test_status_life_cycle(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        $course = Course::factory()->draft()->create();

        $this->assertApiSuccess($this->postJson("/api/v1/courses/{$course->id}/activate"))
            ->assertJsonPath('message', 'Course activated.')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.archived_at', null);

        $this->assertApiSuccess($this->postJson("/api/v1/courses/{$course->id}/deactivate"))
            ->assertJsonPath('message', 'Course deactivated.')
            ->assertJsonPath('data.status', 'inactive');

        $this->assertApiSuccess($this->postJson("/api/v1/courses/{$course->id}/activate"))->assertJsonPath('data.status', 'active');

        $archived = $this->assertApiSuccess($this->postJson("/api/v1/courses/{$course->id}/archive"))
            ->assertJsonPath('message', 'Course archived.')
            ->assertJsonPath('data.status', 'archived');
        $this->assertNotNull($archived->json('data.archived_at'));
        $this->assertNotNull($course->fresh()->archived_at);

        $this->assertApiSuccess($this->postJson("/api/v1/courses/{$course->id}/activate"))
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.archived_at', null);
        $this->assertNull($course->fresh()->archived_at);

        $events = AuditLog::where('auditable_type', $course->getMorphClass())->where('auditable_id', $course->id)
            ->where('event', 'like', 'course.%')->orderBy('id')->pluck('event')->all();
        $this->assertSame(['course.activated', 'course.deactivated', 'course.activated', 'course.archived', 'course.activated'], $events);

        $archiveAudit = AuditLog::where('event', 'course.archived')->sole();
        $this->assertSame('active', $archiveAudit->old_values['status']);
        $this->assertSame('archived', $archiveAudit->new_values['status']);
    }

    public function test_invalid_status_transitions_are_conflicts(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        $active = Course::factory()->active()->create();
        $draft = Course::factory()->draft()->create();
        $archived = Course::factory()->archived()->create();

        $this->assertApiError($this->postJson("/api/v1/courses/{$active->id}/activate"), 409)
            ->assertJsonPath('code', 'invalid_status_transition')
            ->assertJsonPath('message', 'This course is already active.');
        $this->assertApiError($this->postJson("/api/v1/courses/{$draft->id}/deactivate"), 409)
            ->assertJsonPath('message', 'Only active courses can be deactivated. This course is Draft.');
        $this->assertApiError($this->postJson("/api/v1/courses/{$archived->id}/deactivate"), 409);
        $this->assertApiError($this->postJson("/api/v1/courses/{$archived->id}/archive"), 409)
            ->assertJsonPath('message', 'This course is already archived.');

        $this->assertSame(CourseStatus::Draft, $draft->fresh()->status);
        $this->assertSame(0, AuditLog::where('event', 'like', 'course.%')->count());
    }

    public function test_draft_and_inactive_courses_can_be_archived(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        $draft = Course::factory()->draft()->create();
        $inactive = Course::factory()->inactive()->create();

        $this->postJson("/api/v1/courses/{$draft->id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->postJson("/api/v1/courses/{$inactive->id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
    }

    public function test_status_actions_require_courses_edit(): void
    {
        $course = Course::factory()->draft()->create();
        $this->assertApiError($this->postJson("/api/v1/courses/{$course->id}/activate"), 401);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->postJson("/api/v1/courses/{$course->id}/activate"), 403);
        $this->assertApiError($this->postJson("/api/v1/courses/{$course->id}/archive"), 403);
        $this->assertSame(CourseStatus::Draft, $course->fresh()->status);
    }

    // ----------------------------------------------------------------- statistics

    public function test_statistics_summarise_enrollments_revenue_batches_and_documents(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00'));
        $this->actingAsRole('Instructor');
        $course = Course::factory()->active()->create(['regular_fee' => '30000.00']);

        $paid = Enrollment::factory()->for($course)->create(['enrollment_date' => '2026-12-01']);
        Invoice::factory()->for($paid)->paid()->create();

        $partial = Enrollment::factory()->for($course)->create(['enrollment_date' => '2026-11-10']);
        $partialInvoice = Invoice::factory()->for($partial)->partiallyPaid()->create();
        Payment::factory()->for($partialInvoice)->voided()->create(['amount' => '1000.00']);

        $cancelled = Enrollment::factory()->for($course)->create(['enrollment_date' => '2026-06-05']);
        Invoice::factory()->for($cancelled)->cancelled()->create();

        Enrollment::factory()->for($course)->pendingApproval()->create(['enrollment_date' => '2026-01-15']);
        Enrollment::factory()->for($course)->rejected()->create(['enrollment_date' => '2026-12-02']);
        Enrollment::factory()->for($course)->completed()->create(['enrollment_date' => '2025-11-20']);

        $other = Course::factory()->active()->create(['regular_fee' => '9000.00']);
        Invoice::factory()->for(Enrollment::factory()->for($other)->create(['enrollment_date' => '2026-12-01']))->paid()->create();

        Batch::factory()->for($course)->upcoming()->create();
        Batch::factory()->for($course)->running()->create();
        Batch::factory()->for($course)->cancelled()->create();
        Batch::factory()->for($course)->create()->delete();
        CourseDocument::factory()->count(2)->for($course)->create();
        CourseDocument::factory()->for($course)->create()->delete();
        CourseModule::factory()->count(3)->for($course)->create();

        $response = $this->getJson("/api/v1/courses/{$course->id}/statistics");

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.course', ['id' => $course->id, 'code' => $course->code, 'name' => $course->name])
            ->assertJsonPath('data.enrollments.total', 5)
            ->assertJsonPath('data.enrollments.active', 2)
            ->assertJsonPath('data.enrollments.by_status', [
                ['status' => 'pending_approval', 'label' => 'Pending Approval', 'count' => 1],
                ['status' => 'active', 'label' => 'Active', 'count' => 2],
                ['status' => 'completed', 'label' => 'Completed', 'count' => 1],
                ['status' => 'cancelled', 'label' => 'Cancelled', 'count' => 1],
                ['status' => 'transferred', 'label' => 'Transferred', 'count' => 0],
                ['status' => 'rejected', 'label' => 'Rejected', 'count' => 1],
            ])
            ->assertJsonPath('data.revenue', ['total' => '60000.00', 'collected' => '45000.00', 'outstanding' => '15000.00'])
            ->assertJsonPath('data.batches.total', 3)
            ->assertJsonPath('data.batches.by_status', [
                ['status' => 'upcoming', 'label' => 'Upcoming', 'count' => 1],
                ['status' => 'running', 'label' => 'Running', 'count' => 1],
                ['status' => 'completed', 'label' => 'Completed', 'count' => 0],
                ['status' => 'cancelled', 'label' => 'Cancelled', 'count' => 1],
            ])
            ->assertJsonPath('data.documents_count', 2)
            ->assertJsonPath('data.modules_count', 3)
            ->assertJsonCount(12, 'data.monthly_enrollments')
            ->assertJsonPath('data.monthly_enrollments.0', ['month' => '2026-01', 'label' => 'Jan 2026', 'count' => 1])
            ->assertJsonPath('data.monthly_enrollments.1', ['month' => '2026-02', 'label' => 'Feb 2026', 'count' => 0])
            ->assertJsonPath('data.monthly_enrollments.5', ['month' => '2026-06', 'label' => 'Jun 2026', 'count' => 1])
            ->assertJsonPath('data.monthly_enrollments.10', ['month' => '2026-11', 'label' => 'Nov 2026', 'count' => 1])
            ->assertJsonPath('data.monthly_enrollments.11', ['month' => '2026-12', 'label' => 'Dec 2026', 'count' => 1]);

        $this->assertSame(4, array_sum(array_column($response->json('data.monthly_enrollments'), 'count')));
    }

    public function test_statistics_of_an_empty_course_are_zero(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-31 18:00:00'));
        $this->actingAsUserWithPermissions(['courses.view']);
        $course = Course::factory()->draft()->create();

        $response = $this->assertApiSuccess($this->getJson("/api/v1/courses/{$course->id}/statistics"))
            ->assertJsonPath('data.enrollments.total', 0)
            ->assertJsonPath('data.revenue', ['total' => '0.00', 'collected' => '0.00', 'outstanding' => '0.00'])
            ->assertJsonPath('data.batches.total', 0)
            ->assertJsonPath('data.documents_count', 0)
            ->assertJsonPath('data.monthly_enrollments.0.month', '2025-04')
            ->assertJsonPath('data.monthly_enrollments.11.month', '2026-03');

        $this->assertSame([0], array_values(array_unique(array_column($response->json('data.monthly_enrollments'), 'count'))));
    }

    public function test_statistics_require_courses_view(): void
    {
        $course = Course::factory()->create();
        $this->assertApiError($this->getJson("/api/v1/courses/{$course->id}/statistics"), 401);

        $this->actingAsUserWithPermissions(['students.view']);
        $this->assertApiError($this->getJson("/api/v1/courses/{$course->id}/statistics"), 403);
    }
}
