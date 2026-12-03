<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\CourseCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/course-categories'), 401);
        $this->assertApiError($this->postJson('/api/v1/course-categories', ['name' => 'Networking']), 401);
        $this->assertApiError($this->getJson('/api/v1/course-categories/options'), 401);
    }

    public function test_index_requires_course_categories_view(): void
    {
        $this->actingAsUserWithPermissions(['courses.view']);

        $this->assertApiError($this->getJson('/api/v1/course-categories'), 403);
    }

    public function test_index_lists_categories_with_course_counts(): void
    {
        $this->actingAsRole('Course Coordinator');
        $web = CourseCategory::factory()->create(['name' => 'Web Development Bootcamp', 'slug' => 'web-development-bootcamp']);
        $design = CourseCategory::factory()->inactive()->create(['name' => 'Graphic Design Diploma', 'slug' => 'graphic-design-diploma']);
        Course::factory()->count(2)->for($web, 'category')->create();
        Course::factory()->for($web, 'category')->create()->delete();

        $response = $this->getJson('/api/v1/course-categories');

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.name', 'Graphic Design Diploma')
            ->assertJsonPath('data.0.is_active', false)
            ->assertJsonPath('data.0.courses_count', 0)
            ->assertJsonPath('data.1.id', $web->id)
            ->assertJsonPath('data.1.slug', 'web-development-bootcamp')
            ->assertJsonPath('data.1.courses_count', 2)
            ->assertJsonPath('data.1.can', ['edit' => true, 'delete' => false]);

        $this->getJson('/api/v1/course-categories?search=web')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $web->id);
        $this->getJson('/api/v1/course-categories?filter[is_active]=0')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $design->id);
        $this->getJson('/api/v1/course-categories?filter[is_active]=true')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $web->id);
        $this->getJson('/api/v1/course-categories?sort=-courses_count')->assertJsonPath('data.0.id', $web->id);
        $this->getJson('/api/v1/course-categories?sort=-name')->assertJsonPath('data.0.id', $web->id);
    }

    public function test_index_rejects_unknown_filters_and_sorts(): void
    {
        $this->actingAsRole('Administrator');

        $this->assertApiError($this->getJson('/api/v1/course-categories?filter[slug]=web'), 400);
        $this->assertApiError($this->getJson('/api/v1/course-categories?sort=description'), 400);
        $this->assertApiError($this->getJson('/api/v1/course-categories?filter[is_active]=maybe'), 422)
            ->assertJsonValidationErrors('filter.is_active');
    }

    public function test_category_can_be_created_with_a_generated_slug(): void
    {
        $this->actingAsRole('Course Coordinator');

        $response = $this->postJson('/api/v1/course-categories', [
            'name' => '  Cyber   Security  ',
            'description' => 'Ethical hacking and defence.',
        ]);

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Course category created successfully.')
            ->assertJsonPath('data.name', 'Cyber Security')
            ->assertJsonPath('data.slug', 'cyber-security')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.courses_count', 0);

        $category = CourseCategory::where('name', 'Cyber Security')->sole();
        $this->assertSame(1, AuditLog::where('event', 'created')->where('auditable_type', $category->getMorphClass())->where('auditable_id', $category->id)->count());
    }

    public function test_slug_stays_unique_including_soft_deleted_categories(): void
    {
        $this->actingAsRole('Administrator');
        CourseCategory::factory()->create(['name' => 'Data-Science', 'slug' => 'data-science']);
        CourseCategory::factory()->create(['name' => 'Data Science!', 'slug' => 'data-science-2'])->delete();

        $this->postJson('/api/v1/course-categories', ['name' => 'Data Science', 'is_active' => false])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'data-science-3')
            ->assertJsonPath('data.is_active', false);
    }

    public function test_store_validation(): void
    {
        $this->actingAsRole('Administrator');
        CourseCategory::factory()->create(['name' => 'Networking']);
        CourseCategory::factory()->create(['name' => 'Archived Category'])->delete();

        $this->assertApiError($this->postJson('/api/v1/course-categories', [
            'name' => '',
            'description' => str_repeat('a', 2001),
            'is_active' => 'perhaps',
        ]), 422)->assertJsonValidationErrors(['name', 'description', 'is_active']);

        $this->assertApiError($this->postJson('/api/v1/course-categories', ['name' => 'Networking']), 422)
            ->assertJsonValidationErrors('name');
        $this->assertApiError($this->postJson('/api/v1/course-categories', ['name' => 'Archived Category']), 422)
            ->assertJsonValidationErrors('name');
        $this->assertApiError($this->postJson('/api/v1/course-categories', ['name' => str_repeat('x', 101)]), 422)
            ->assertJsonValidationErrors('name');
    }

    public function test_store_requires_course_categories_create(): void
    {
        $this->actingAsUserWithPermissions(['course_categories.view']);

        $this->assertApiError($this->postJson('/api/v1/course-categories', ['name' => 'Networking']), 403);
        $this->assertDatabaseMissing('course_categories', ['name' => 'Networking']);
    }

    public function test_show_returns_the_category(): void
    {
        $this->actingAsUserWithPermissions(['course_categories.view']);
        $category = CourseCategory::factory()->create();
        Course::factory()->for($category, 'category')->create();

        $this->assertApiSuccess($this->getJson("/api/v1/course-categories/{$category->id}"))
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.courses_count', 1)
            ->assertJsonPath('data.can', ['edit' => false, 'delete' => false]);

        $this->assertApiError($this->getJson('/api/v1/course-categories/999999'), 404);
    }

    public function test_renaming_regenerates_the_slug(): void
    {
        $this->actingAsUserWithPermissions(['course_categories.edit']);
        $category = CourseCategory::factory()->create(['name' => 'Office Apps', 'slug' => 'office-apps']);
        CourseCategory::factory()->create(['name' => 'Office Application', 'slug' => 'office-applications']);

        $this->assertApiSuccess($this->putJson("/api/v1/course-categories/{$category->id}", [
            'name' => 'Office Applications',
            'description' => null,
            'is_active' => '0',
        ]))
            ->assertJsonPath('message', 'Course category updated successfully.')
            ->assertJsonPath('data.name', 'Office Applications')
            ->assertJsonPath('data.slug', 'office-applications-2')
            ->assertJsonPath('data.is_active', false);

        // Same name: the slug is kept; omitted is_active keeps the current value.
        $this->putJson("/api/v1/course-categories/{$category->id}", ['name' => 'Office Applications'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'office-applications-2')
            ->assertJsonPath('data.is_active', false);

        $audit = AuditLog::where('event', 'updated')->where('auditable_id', $category->id)->where('auditable_type', $category->getMorphClass())->firstOrFail();
        $this->assertSame('Office Apps', $audit->old_values['name']);
    }

    public function test_update_keeps_its_own_name_unique_check_and_requires_permission(): void
    {
        $this->actingAsUserWithPermissions(['course_categories.edit']);
        $category = CourseCategory::factory()->create(['name' => 'Programming']);
        CourseCategory::factory()->create(['name' => 'Networking']);

        $this->putJson("/api/v1/course-categories/{$category->id}", ['name' => 'Programming'])->assertOk();
        $this->assertApiError($this->putJson("/api/v1/course-categories/{$category->id}", ['name' => 'Networking']), 422)
            ->assertJsonValidationErrors('name');

        $this->actingAsUserWithPermissions(['course_categories.view']);
        $this->assertApiError($this->putJson("/api/v1/course-categories/{$category->id}", ['name' => 'Coding']), 403);
    }

    public function test_category_with_courses_cannot_be_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $category = CourseCategory::factory()->create();
        Course::factory()->count(2)->for($category, 'category')->create();

        $this->assertApiError($this->deleteJson("/api/v1/course-categories/{$category->id}"), 409)
            ->assertJsonPath('code', 'category_has_courses')
            ->assertJsonPath('message', 'This category has 2 courses. Move them to another category or deactivate the category instead.');

        $this->assertNotSoftDeleted($category);
    }

    public function test_empty_category_is_soft_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $category = CourseCategory::factory()->create();
        Course::factory()->for($category, 'category')->create()->delete();

        $this->assertApiSuccess($this->deleteJson("/api/v1/course-categories/{$category->id}"))
            ->assertJsonPath('message', 'Course category deleted.');

        $this->assertSoftDeleted($category);
        $this->assertApiError($this->getJson("/api/v1/course-categories/{$category->id}"), 404);
    }

    public function test_delete_requires_course_categories_delete(): void
    {
        $this->actingAsRole('Course Coordinator');
        $category = CourseCategory::factory()->create();

        $this->assertApiError($this->deleteJson("/api/v1/course-categories/{$category->id}"), 403);
        $this->assertNotSoftDeleted($category);
    }

    public function test_options_list_active_categories_for_course_forms(): void
    {
        $this->actingAsUserWithPermissions(['courses.create']);
        $web = CourseCategory::factory()->create(['name' => 'Web Development Diploma', 'slug' => 'web-development-diploma']);
        CourseCategory::factory()->create(['name' => 'Networking Bootcamp', 'slug' => 'networking-bootcamp']);
        CourseCategory::factory()->inactive()->create(['name' => 'Web Development Bootcamp', 'slug' => 'web-development-bootcamp']);

        $this->assertApiSuccess($this->getJson('/api/v1/course-categories/options?search=web'))
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => [['id' => $web->id, 'label' => 'Web Development Diploma', 'name' => 'Web Development Diploma', 'slug' => 'web-development-diploma']],
            ]);

        $this->getJson('/api/v1/course-categories/options')->assertJsonCount(2, 'data');

        $this->actingAsUserWithPermissions(['students.view']);
        $this->assertApiError($this->getJson('/api/v1/course-categories/options'), 403);
    }
}
