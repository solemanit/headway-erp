<?php

namespace Tests\Unit\Academic;

use App\Models\Course;
use App\Models\CourseCategory;
use App\Services\Academic\CourseCategoryService;
use App\Services\Academic\CourseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CodeAndSlugGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_code_appends_copy_suffixes(): void
    {
        $service = app(CourseService::class);

        $this->assertSame('WEB-101-COPY', $service->duplicateCode('WEB-101'));

        Course::factory()->create(['code' => 'WEB-101-COPY']);
        $this->assertSame('WEB-101-COPY-2', $service->duplicateCode('WEB-101'));

        // Soft-deleted courses still own their code (unique index).
        Course::factory()->create(['code' => 'WEB-101-COPY-2'])->delete();
        $this->assertSame('WEB-101-COPY-3', $service->duplicateCode('WEB-101'));
    }

    public function test_duplicate_code_stays_within_thirty_characters(): void
    {
        $service = app(CourseService::class);
        $long = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ-123'; // 30 characters

        $code = $service->duplicateCode($long);
        $this->assertSame('ABCDEFGHIJKLMNOPQRSTUVWXY-COPY', $code);
        $this->assertSame(30, strlen($code));

        Course::factory()->create(['code' => $code]);
        $second = $service->duplicateCode($long);
        $this->assertSame('ABCDEFGHIJKLMNOPQRSTUVW-COPY-2', $second);
        $this->assertSame(30, strlen($second));
    }

    public function test_duplicate_code_does_not_leave_a_double_dash(): void
    {
        // Truncation would end on "-": it is trimmed before the suffix.
        $this->assertSame('ABCDEFGHIJKLMNOPQRSTUVWX-COPY', app(CourseService::class)->duplicateCode('ABCDEFGHIJKLMNOPQRSTUVWX-YZ12'));
    }

    public function test_unique_slug_is_derived_from_the_name(): void
    {
        $service = app(CourseCategoryService::class);

        $this->assertSame('web-mobile-development', $service->uniqueSlug('Web & Mobile Development'));
        $this->assertSame('category', $service->uniqueSlug('!!!'));
    }

    public function test_unique_slug_adds_numeric_suffixes_including_for_trashed_categories(): void
    {
        $service = app(CourseCategoryService::class);
        $first = CourseCategory::factory()->create(['name' => 'Networking', 'slug' => 'networking']);

        $this->assertSame('networking-2', $service->uniqueSlug('Networking'));

        CourseCategory::factory()->create(['name' => 'Networking Old', 'slug' => 'networking-2'])->delete();
        $this->assertSame('networking-3', $service->uniqueSlug('Networking'));

        // A category keeps its own slug when renamed to the same name.
        $this->assertSame('networking', $service->uniqueSlug('Networking', $first->id));
    }

    public function test_unique_slug_stays_within_the_column_length(): void
    {
        $service = app(CourseCategoryService::class);
        $name = str_repeat('a', 150);

        $slug = $service->uniqueSlug($name);
        $this->assertSame(str_repeat('a', 120), $slug);

        CourseCategory::factory()->create(['name' => 'Long', 'slug' => $slug]);
        $second = $service->uniqueSlug($name);
        $this->assertSame(str_repeat('a', 118).'-2', $second);
        $this->assertSame(120, strlen($second));
    }
}
