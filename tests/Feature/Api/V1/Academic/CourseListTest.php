<?php

namespace Tests\Feature\Api\V1\Academic;

use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\CourseDocument;
use App\Models\Employee;
use App\Models\Enrollment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class CourseListTest extends TestCase
{
    use RefreshDatabase;

    private Course $web;

    private Course $design;

    private Course $network;

    private CourseCategory $webCategory;

    private CourseCategory $designCategory;

    private Employee $instructor;

    private Employee $coordinator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->webCategory = CourseCategory::factory()->create(['name' => 'Web Development Bootcamp']);
        $this->designCategory = CourseCategory::factory()->create(['name' => 'Graphic Design Diploma']);
        $this->instructor = Employee::factory()->instructor()->create(['name' => 'Tanvir Hasan']);
        $this->coordinator = Employee::factory()->create(['name' => 'Nusrat Jahan']);

        $this->web = Course::factory()->active()->create([
            'code' => 'WEB-101', 'name' => 'Laravel Web Application', 'course_category_id' => $this->webCategory->id,
            'regular_fee' => '25000.00', 'start_date' => '2027-01-10', 'instructor_id' => $this->instructor->id,
            'coordinator_id' => $this->coordinator->id, 'duration' => 5, 'duration_unit' => 'months',
        ]);
        $this->design = Course::factory()->draft()->notDiscountEligible()->create([
            'code' => 'GD-201', 'name' => 'Graphic Design Masterclass', 'course_category_id' => $this->designCategory->id,
            'regular_fee' => '15000.00', 'start_date' => '2027-03-01',
        ]);
        $this->network = Course::factory()->archived()->create([
            'code' => 'NET-301', 'name' => 'CCNA Routing', 'course_category_id' => null, 'regular_fee' => '22000.00', 'start_date' => null,
        ]);

        Enrollment::factory()->for($this->web)->create();
        Enrollment::factory()->for($this->web)->cancelled()->create();
        Batch::factory()->for($this->web)->create();
        CourseDocument::factory()->for($this->web)->create();
    }

    public function test_guests_and_users_without_permission_are_rejected(): void
    {
        $this->assertApiError($this->getJson('/api/v1/courses'), 401);

        $this->actingAsUserWithPermissions(['students.view']);
        $this->assertApiError($this->getJson('/api/v1/courses'), 403);
    }

    public function test_index_lists_courses_with_relations_and_counts(): void
    {
        $this->actingAsRole('Accountant');

        $response = $this->getJson('/api/v1/courses');

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.code', 'GD-201')
            ->assertJsonPath('data.1.code', 'NET-301')
            ->assertJsonPath('data.2.code', 'WEB-101')
            ->assertJsonPath('data.2.regular_fee', '25000.00')
            ->assertJsonPath('data.2.category.name', 'Web Development Bootcamp')
            ->assertJsonPath('data.2.instructor.name', 'Tanvir Hasan')
            ->assertJsonPath('data.2.coordinator.name', 'Nusrat Jahan')
            ->assertJsonPath('data.2.enrollments_count', 2)
            ->assertJsonPath('data.2.active_enrollments_count', 1)
            ->assertJsonPath('data.2.batches_count', 1)
            ->assertJsonPath('data.2.documents_count', 1)
            ->assertJsonPath('data.1.status', 'archived')
            ->assertJsonPath('data.1.category', null);

        $this->assertNotNull($response->json('data.1.archived_at'));
        $this->assertArrayNotHasKey('modules', $response->json('data.2'));
    }

    public function test_index_filters(): void
    {
        $this->actingAsUserWithPermissions(['courses.view']);

        $codes = fn (string $query): array => array_column($this->getJson('/api/v1/courses?'.$query)->assertOk()->json('data'), 'code');

        $this->assertSame(['WEB-101'], $codes('filter[status]=active'));
        $this->assertSame(['GD-201'], $codes("filter[course_category_id]={$this->designCategory->id}"));
        $this->assertSame(['WEB-101'], $codes("filter[instructor_id]={$this->instructor->id}"));
        $this->assertSame(['WEB-101'], $codes("filter[coordinator_id]={$this->coordinator->id}"));
        $this->assertSame(['GD-201'], $codes('filter[is_discount_eligible]=0'));
        $this->assertSame(['NET-301', 'WEB-101'], $codes('filter[is_discount_eligible]=true'));
        $this->assertSame(['GD-201'], $codes('filter[start_date_from]=2027-02-01'));
        $this->assertSame(['WEB-101'], $codes('filter[start_date_to]=2027-01-10'));
        $this->assertSame(['GD-201', 'WEB-101'], $codes('filter[start_date_from]=2027-01-10&filter[start_date_to]=2027-03-01'));
        $this->assertSame(['GD-201'], $codes('search=graphic'));
        $this->assertSame(['NET-301'], $codes('search=net-3'));
    }

    public function test_index_sorts_and_includes(): void
    {
        $this->actingAsUserWithPermissions(['courses.view']);

        $codes = fn (string $query): array => array_column($this->getJson('/api/v1/courses?'.$query)->assertOk()->json('data'), 'code');

        $this->assertSame(['WEB-101', 'NET-301', 'GD-201'], $codes('sort=-regular_fee'));
        $this->assertSame(['NET-301', 'GD-201', 'WEB-101'], $codes('sort=name'));
        $this->assertSame(['WEB-101', 'GD-201'], array_slice($codes('sort=start_date'), -2));

        $response = $this->getJson('/api/v1/courses?include=category&filter[status]=active')->assertOk();
        $this->assertSame('Web Development Bootcamp', $response->json('data.0.category.name'));
        $this->assertArrayNotHasKey('instructor', $response->json('data.0'));

        $this->getJson('/api/v1/courses?per_page=1&page=2')->assertJsonPath('meta.per_page', 1)->assertJsonPath('meta.current_page', 2)->assertJsonPath('data.0.code', 'NET-301');
    }

    public function test_index_rejects_invalid_query_parameters(): void
    {
        $this->actingAsUserWithPermissions(['courses.view']);

        $this->assertApiError($this->getJson('/api/v1/courses?sort=description'), 400);
        $this->assertApiError($this->getJson('/api/v1/courses?filter[name]=web'), 400);
        $this->assertApiError($this->getJson('/api/v1/courses?include=enrollments'), 400);
        $this->assertApiError($this->getJson('/api/v1/courses?filter[status]=deleted&filter[start_date_from]=01-01-2027&per_page=500'), 422)
            ->assertJsonValidationErrors(['filter.status', 'filter.start_date_from', 'per_page']);
    }

    public function test_options_return_active_courses_for_select_boxes(): void
    {
        $this->actingAsUserWithPermissions(['enrollments.create']);
        $second = Course::factory()->active()->notDiscountEligible()->create(['code' => 'WEB-102', 'name' => 'React Front-end', 'regular_fee' => '18000.00']);

        $this->assertApiSuccess($this->getJson('/api/v1/courses/options'))
            ->assertExactJson([
                'success' => true,
                'message' => null,
                'data' => [
                    ['id' => $this->web->id, 'label' => 'WEB-101 · Laravel Web Application', 'code' => 'WEB-101', 'name' => 'Laravel Web Application', 'regular_fee' => '25000.00', 'is_discount_eligible' => true],
                    ['id' => $second->id, 'label' => 'WEB-102 · React Front-end', 'code' => 'WEB-102', 'name' => 'React Front-end', 'regular_fee' => '18000.00', 'is_discount_eligible' => false],
                ],
            ]);

        $this->getJson('/api/v1/courses/options?search=react')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id);
        $this->getJson('/api/v1/courses/options?search=graphic')->assertJsonCount(0, 'data');

        $this->actingAsUserWithPermissions(['students.view']);
        $this->assertApiError($this->getJson('/api/v1/courses/options'), 403);
    }

    public function test_export_xlsx_uses_the_list_filters(): void
    {
        $this->actingAsRole('Course Coordinator');

        $response = $this->get('/api/v1/courses/export?format=xlsx&filter[is_discount_eligible]=1&sort=-regular_fee');

        $response->assertOk();
        $base = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $base);
        $this->assertStringContainsString('attachment; filename=courses-', (string) $response->headers->get('Content-Disposition'));

        $sheet = IOFactory::load($base->getFile()->getPathname())->getActiveSheet();
        $this->assertSame(
            ['Code', 'Course', 'Category', 'Instructor', 'Duration', 'Regular Fee', 'Status', 'Start Date', 'Discount Eligible', 'Active Enrollments', 'Total Enrollments'],
            $sheet->rangeToArray('A1:K1')[0],
        );
        $this->assertSame(3, $sheet->getHighestRow());
        $this->assertSame('WEB-101', $sheet->getCell('A2')->getValue());
        $this->assertSame('Web Development Bootcamp', $sheet->getCell('C2')->getValue());
        $this->assertSame('Tanvir Hasan', $sheet->getCell('D2')->getValue());
        $this->assertSame('5 Months', $sheet->getCell('E2')->getValue());
        $this->assertEquals(25000, $sheet->getCell('F2')->getValue());
        $this->assertSame('Active', $sheet->getCell('G2')->getValue());
        $this->assertSame('Yes', $sheet->getCell('I2')->getValue());
        $this->assertEquals(1, $sheet->getCell('J2')->getValue());
        $this->assertEquals(2, $sheet->getCell('K2')->getValue());
        $this->assertSame('NET-301', $sheet->getCell('A3')->getValue());
    }

    public function test_export_pdf(): void
    {
        $this->actingAsRole('Administrator');

        $response = $this->get("/api/v1/courses/export?format=pdf&search=web&filter[course_category_id]={$this->webCategory->id}&filter[status]=active");

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename=courses-', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
    }

    public function test_export_validation_permission_and_row_limit(): void
    {
        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/courses/export?format=xlsx'), 403);

        $this->actingAsRole('Administrator');
        $this->assertApiError($this->getJson('/api/v1/courses/export?format=csv'), 422)->assertJsonValidationErrors('format');

        config(['erp.exports.pdf_max_rows' => 2]);
        $this->assertApiError($this->getJson('/api/v1/courses/export?format=pdf'), 422)->assertJsonPath('code', 'export_too_large');
    }
}
