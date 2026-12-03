<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseDocument;
use App\Models\CourseModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseModulesTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->create();
    }

    /** @return list<CourseModule> */
    private function modules(int $count): array
    {
        $modules = [];
        foreach (range(1, $count) as $position) {
            $modules[] = CourseModule::factory()->for($this->course)->create(['title' => "Module {$position}", 'sort_order' => $position]);
        }

        return $modules;
    }

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/modules"), 401);
        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules", ['title' => 'Intro']), 401);
    }

    public function test_modules_are_listed_in_order(): void
    {
        $this->actingAsRole('Employee');
        [$first, $second] = $this->modules(2);
        $second->update(['sort_order' => 0]);
        CourseDocument::factory()->forModule($first)->create();
        CourseModule::factory()->create(['title' => 'Other course']);

        $this->assertApiSuccess($this->getJson("/api/v1/courses/{$this->course->id}/modules"))
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.1.documents_count', 1)
            ->assertJsonPath('data.1.course_id', $this->course->id);
    }

    public function test_reading_modules_requires_courses_view(): void
    {
        $this->actingAsUserWithPermissions(['students.view']);
        [$module] = $this->modules(1);

        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/modules"), 403);
        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/modules/{$module->id}"), 403);
    }

    public function test_new_modules_are_appended_last(): void
    {
        $this->actingAsRole('Course Coordinator');
        $this->modules(2);

        $response = $this->postJson("/api/v1/courses/{$this->course->id}/modules", [
            'title' => '  Deployment   & DevOps ',
            'description' => 'CI/CD pipelines.',
            'duration_hours' => '7.5',
        ]);

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Module added successfully.')
            ->assertJsonPath('data.title', 'Deployment & DevOps')
            ->assertJsonPath('data.sort_order', 3)
            ->assertJsonPath('data.duration_hours', '7.50')
            ->assertJsonPath('data.documents_count', 0);

        $this->postJson("/api/v1/courses/{$this->course->id}/modules", ['title' => 'Capstone'])
            ->assertCreated()
            ->assertJsonPath('data.sort_order', 4)
            ->assertJsonPath('data.duration_hours', null);

        $emptyCourse = Course::factory()->create();
        $this->postJson("/api/v1/courses/{$emptyCourse->id}/modules", ['title' => 'First'])->assertCreated()->assertJsonPath('data.sort_order', 1);
    }

    public function test_store_validation_and_permission(): void
    {
        $this->actingAsRole('Course Coordinator');

        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules", [
            'title' => '',
            'description' => str_repeat('d', 5001),
            'duration_hours' => '10000',
        ]), 422)->assertJsonValidationErrors(['title', 'description', 'duration_hours']);

        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules", ['title' => 'x', 'duration_hours' => '1.234']), 422)
            ->assertJsonValidationErrors('duration_hours');

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules", ['title' => 'Intro']), 403);
        $this->assertSame(0, $this->course->modules()->count());
    }

    public function test_module_can_be_shown_and_updated(): void
    {
        $this->actingAsUserWithPermissions(['courses.view', 'courses.edit']);
        [$module] = $this->modules(1);

        $this->assertApiSuccess($this->getJson("/api/v1/courses/{$this->course->id}/modules/{$module->id}"))
            ->assertJsonPath('data.id', $module->id)
            ->assertJsonPath('data.title', 'Module 1');

        $this->assertApiSuccess($this->putJson("/api/v1/courses/{$this->course->id}/modules/{$module->id}", [
            'title' => 'Introduction',
            'description' => null,
            'duration_hours' => 4,
        ]))
            ->assertJsonPath('message', 'Module updated successfully.')
            ->assertJsonPath('data.title', 'Introduction')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.duration_hours', '4.00')
            ->assertJsonPath('data.sort_order', 1);

        $audit = AuditLog::where('event', 'updated')->where('auditable_type', $module->getMorphClass())->where('auditable_id', $module->id)->sole();
        $this->assertSame('Module 1', $audit->old_values['title']);
    }

    public function test_modules_are_scoped_to_their_course(): void
    {
        $this->actingAsRole('Administrator');
        $foreign = CourseModule::factory()->create();

        $this->assertApiError($this->getJson("/api/v1/courses/{$this->course->id}/modules/{$foreign->id}"), 404);
        $this->assertApiError($this->putJson("/api/v1/courses/{$this->course->id}/modules/{$foreign->id}", ['title' => 'Hijack']), 404);
        $this->assertApiError($this->deleteJson("/api/v1/courses/{$this->course->id}/modules/{$foreign->id}"), 404);
        $this->assertSame(1, CourseModule::whereKey($foreign->id)->count());
    }

    public function test_deleting_a_module_closes_the_gap_and_keeps_its_documents(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        [$first, $second, $third] = $this->modules(3);
        $document = CourseDocument::factory()->forModule($second)->create();

        $this->assertApiSuccess($this->deleteJson("/api/v1/courses/{$this->course->id}/modules/{$second->id}"))
            ->assertJsonPath('message', 'Module deleted.');

        $this->assertModelMissing($second);
        $this->assertSame(1, $first->fresh()->sort_order);
        $this->assertSame(2, $third->fresh()->sort_order);
        $this->assertNull($document->fresh()->course_module_id);
        $this->assertSame($this->course->id, $document->fresh()->course_id);
        $this->assertSame(1, AuditLog::where('event', 'deleted')->where('auditable_type', $second->getMorphClass())->where('auditable_id', $second->id)->count());
    }

    public function test_modules_can_be_reordered(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        [$first, $second, $third] = $this->modules(3);

        $response = $this->postJson("/api/v1/courses/{$this->course->id}/modules/reorder", ['ids' => [$third->id, $first->id, $second->id]]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Modules reordered successfully.')
            ->assertJsonPath('data.0.id', $third->id)
            ->assertJsonPath('data.0.sort_order', 1)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.1.sort_order', 2)
            ->assertJsonPath('data.2.id', $second->id)
            ->assertJsonPath('data.2.sort_order', 3);

        $audit = AuditLog::where('event', 'course.modules_reordered')->sole();
        $this->assertSame(['order' => [$first->id, $second->id, $third->id]], $audit->old_values);
        $this->assertSame(['order' => [$third->id, $first->id, $second->id]], $audit->new_values);
    }

    public function test_reorder_must_list_exactly_the_modules_of_the_course(): void
    {
        $this->actingAsUserWithPermissions(['courses.edit']);
        [$first, $second] = $this->modules(2);
        $foreign = CourseModule::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules/reorder", ['ids' => [$first->id]]), 422)
            ->assertJsonPath('code', 'invalid_module_order')
            ->assertJsonValidationErrors('ids');
        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules/reorder", ['ids' => [$first->id, $second->id, $foreign->id]]), 422)
            ->assertJsonPath('code', 'invalid_module_order');
        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules/reorder", ['ids' => [$first->id, $first->id]]), 422)
            ->assertJsonValidationErrors('ids.1');
        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules/reorder", ['ids' => []]), 422)
            ->assertJsonValidationErrors('ids');

        $this->assertSame(1, $first->fresh()->sort_order);
        $this->assertSame(2, $second->fresh()->sort_order);
    }

    public function test_reorder_requires_courses_edit(): void
    {
        $this->actingAsUserWithPermissions(['courses.view']);
        [$first, $second] = $this->modules(2);

        $this->assertApiError($this->postJson("/api/v1/courses/{$this->course->id}/modules/reorder", ['ids' => [$second->id, $first->id]]), 403);
        $this->assertSame(1, $first->fresh()->sort_order);
    }
}
