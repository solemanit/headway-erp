<?php

namespace Tests\Feature\Api\V1\Students;

use App\Enums\Gender;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Feature\Api\V1\Students\Concerns\BuildsStudentHistory;
use Tests\TestCase;

class StudentListTest extends TestCase
{
    use BuildsStudentHistory, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
    }

    /** @return list<string> */
    private function codes(mixed $response): array
    {
        return array_column($response->json('data'), 'student_code');
    }

    public function test_list_rows_carry_enrollment_counts_and_total_due(): void
    {
        $this->actingAsRole('Admission Officer');
        $history = $this->studentWithHistory(['student_code' => 'HIT-2026-50001']);
        Student::factory()->create(['student_code' => 'HIT-2026-50002']);

        $response = $this->getJson('/api/v1/students?sort=student_code');

        $this->assertApiSuccess($response)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('data.0.id', $history['student']->id)
            ->assertJsonPath('data.0.enrollments_count', 4)
            ->assertJsonPath('data.0.active_enrollments_count', 2)
            ->assertJsonPath('data.0.total_due', '8500.50')
            ->assertJsonPath('data.0.can.delete', false)
            ->assertJsonPath('data.1.enrollments_count', 0)
            ->assertJsonPath('data.1.active_enrollments_count', 0)
            ->assertJsonPath('data.1.total_due', '0.00')
            ->assertJsonMissingPath('data.0.summary');
    }

    public function test_total_due_sums_every_open_invoice_exactly(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = $this->studentOwing('1000.10', '0.00');
        $course = Course::factory()->create(['regular_fee' => '2000.20']);
        $enrollment = Enrollment::factory()->for($student)->for($course)->create(['enrollment_date' => '2026-11-20']);
        Invoice::factory()->for($enrollment)->partiallyPaid()->create();

        $this->assertApiSuccess($this->getJson('/api/v1/students'))
            ->assertJsonPath('data.0.total_due', '2000.20');
    }

    public function test_search_matches_code_name_phone_and_email(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->create(['student_code' => 'HIT-2026-50001', 'name' => 'Tanvir Hasan', 'phone' => '01710000001', 'email' => 'tanvir@example.com']);
        Student::factory()->create(['student_code' => 'HIT-2026-50002', 'name' => 'Nusrat Jahan', 'phone' => '01820000002', 'email' => 'nusrat@example.org']);
        Student::factory()->create(['student_code' => 'HIT-2025-50003', 'name' => 'Imran Hossain', 'phone' => '01930000003', 'email' => null]);

        $this->assertSame(['HIT-2026-50001'], $this->codes($this->getJson('/api/v1/students?search=tanvir')));
        $this->assertSame(['HIT-2026-50002'], $this->codes($this->getJson('/api/v1/students?search=01820000002')));
        $this->assertSame(['HIT-2026-50002'], $this->codes($this->getJson('/api/v1/students?search=example.org')));
        $this->assertSame(['HIT-2025-50003'], $this->codes($this->getJson('/api/v1/students?search=HIT-2025')));
        $this->assertSame([], $this->codes($this->getJson('/api/v1/students?search=nobody')));
    }

    public function test_status_gender_and_registration_date_filters(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->create(['student_code' => 'S-1', 'gender' => Gender::Male, 'registration_date' => '2026-01-15']);
        Student::factory()->inactive()->create(['student_code' => 'S-2', 'gender' => Gender::Female, 'registration_date' => '2026-03-31']);
        Student::factory()->suspended()->create(['student_code' => 'S-3', 'gender' => Gender::Female, 'registration_date' => '2026-04-01']);
        Student::factory()->graduated()->create(['student_code' => 'S-4', 'gender' => Gender::Male, 'registration_date' => '2025-12-31']);

        $this->assertSame(['S-1'], $this->codes($this->getJson('/api/v1/students?filter[status]=active&sort=student_code')));
        $this->assertSame(['S-2', 'S-3'], $this->codes($this->getJson('/api/v1/students?filter[status]=inactive,suspended&sort=student_code')));
        $this->assertSame(['S-2', 'S-3'], $this->codes($this->getJson('/api/v1/students?filter[gender]=female&sort=student_code')));
        $this->assertSame(['S-1', 'S-2'], $this->codes($this->getJson(
            '/api/v1/students?filter[registration_from]=2026-01-01&filter[registration_to]=2026-03-31&sort=student_code',
        )));
        $this->assertSame(['S-3', 'S-1'], $this->codes($this->getJson(
            '/api/v1/students?filter[registration_from]=2026-01-15&filter[gender]=male,female&filter[status]=active,suspended&sort=-registration_date',
        )));
    }

    public function test_course_batch_and_due_filters(): void
    {
        $this->actingAsRole('Admission Officer');
        $history = $this->studentWithHistory(['student_code' => 'S-HISTORY']);
        $owing = $this->studentOwing('3000.00', '1000.00', ['student_code' => 'S-OWING']);
        $paidUp = $this->studentOwing('3000.00', '3000.00', ['student_code' => 'S-PAID']);
        Student::factory()->create(['student_code' => 'S-NEW']);

        $courseA = $history['courseA']->id;
        $courseD = $history['courseD']->id;
        $otherCourse = $owing->enrollments()->value('course_id');

        $this->assertSame(['S-HISTORY'], $this->codes($this->getJson("/api/v1/students?filter[course_id]={$courseD}")));
        $this->assertSame(['S-HISTORY', 'S-OWING'], $this->codes($this->getJson("/api/v1/students?filter[course_id]={$courseA},{$otherCourse}&sort=student_code")));
        $this->assertSame(['S-HISTORY'], $this->codes($this->getJson("/api/v1/students?filter[batch_id]={$history['batch']->id}")));
        $this->assertSame(['S-HISTORY', 'S-OWING'], $this->codes($this->getJson('/api/v1/students?filter[has_due]=1&sort=student_code')));
        $this->assertSame(['S-HISTORY', 'S-OWING'], $this->codes($this->getJson('/api/v1/students?filter[has_due]=true&sort=student_code')));
        $this->assertSame(['S-NEW', 'S-PAID'], $this->codes($this->getJson('/api/v1/students?filter[has_due]=0&sort=student_code')));
        $this->assertSame($paidUp->id, $this->getJson('/api/v1/students?filter[has_due]=0&search=S-PAID')->json('data.0.id'));
    }

    public function test_sorting(): void
    {
        $this->actingAsRole('Admission Officer');
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
        Student::factory()->create(['student_code' => 'HIT-2026-50002', 'name' => 'Zahid Hasan', 'registration_date' => '2026-02-01']);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00:00'));
        Student::factory()->create(['student_code' => 'HIT-2026-50003', 'name' => 'Afsana Mimi', 'registration_date' => '2026-01-01']);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00'));
        Student::factory()->create(['student_code' => 'HIT-2026-50001', 'name' => 'Mahmud Ali', 'registration_date' => '2026-03-01']);

        $this->assertSame(['HIT-2026-50001', 'HIT-2026-50003', 'HIT-2026-50002'], $this->codes($this->getJson('/api/v1/students')));
        $this->assertSame(['HIT-2026-50003', 'HIT-2026-50001', 'HIT-2026-50002'], $this->codes($this->getJson('/api/v1/students?sort=name')));
        $this->assertSame(['HIT-2026-50001', 'HIT-2026-50002', 'HIT-2026-50003'], $this->codes($this->getJson('/api/v1/students?sort=student_code')));
        $this->assertSame(['HIT-2026-50001', 'HIT-2026-50002', 'HIT-2026-50003'], $this->codes($this->getJson('/api/v1/students?sort=-registration_date')));
        $this->assertSame(['HIT-2026-50002', 'HIT-2026-50003', 'HIT-2026-50001'], $this->codes($this->getJson('/api/v1/students?sort=created_at')));
    }

    public function test_pagination(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->count(5)->create();

        $this->assertApiSuccess($this->getJson('/api/v1/students?per_page=2&page=3'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.current_page', 3);
    }

    public function test_invalid_list_parameters_are_rejected(): void
    {
        $this->actingAsRole('Admission Officer');

        $this->assertApiError($this->getJson('/api/v1/students?filter[status]=active,expelled'), 422)
            ->assertJsonValidationErrors('filter.status');
        $this->assertApiError($this->getJson('/api/v1/students?filter[gender]=robot'), 422)
            ->assertJsonValidationErrors('filter.gender');
        $this->assertApiError($this->getJson('/api/v1/students?filter[registration_from]=2026-05-01&filter[registration_to]=2026-04-30'), 422)
            ->assertJsonValidationErrors('filter.registration_to');
        $this->assertApiError($this->getJson('/api/v1/students?filter[registration_from]=01-05-2026'), 422)
            ->assertJsonValidationErrors('filter.registration_from');
        $this->assertApiError($this->getJson('/api/v1/students?filter[course_id]=abc'), 422)
            ->assertJsonValidationErrors('filter.course_id');
        $this->assertApiError($this->getJson('/api/v1/students?filter[has_due]=yes'), 422)
            ->assertJsonValidationErrors('filter.has_due');
        $this->assertApiError($this->getJson('/api/v1/students?per_page=500'), 422)
            ->assertJsonValidationErrors('per_page');
        $this->assertApiError($this->getJson('/api/v1/students?filter[photo_path]=x'), 400);
        $this->assertApiError($this->getJson('/api/v1/students?sort=phone'), 400);
    }

    public function test_the_list_runs_a_constant_number_of_queries(): void
    {
        $this->actingAsRole('Admission Officer');
        $this->studentWithHistory();
        $this->studentOwing('5000.00', '2500.00');
        $this->getJson('/api/v1/students')->assertOk(); // warm permission caches

        $first = $this->countQueries(fn () => $this->getJson('/api/v1/students')->assertOk());

        $this->studentWithHistory();
        $this->studentOwing('7000.00', '0.00');
        Student::factory()->count(3)->create();

        $second = $this->countQueries(fn () => $this->getJson('/api/v1/students')->assertJsonCount(7, 'data'));

        $this->assertSame($first, $second);
    }

    public function test_listing_requires_students_view(): void
    {
        $this->actingAsRole('Employee');
        $this->assertApiError($this->getJson('/api/v1/students'), 403)
            ->assertJsonPath('message', 'This action is unauthorized.');

        $this->actingAsRole('Instructor');
        $this->assertApiSuccess($this->getJson('/api/v1/students'))
            ->assertJsonPath('meta.total', 0);
    }

    public function test_listing_requires_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/students'), 401);
    }

    public function test_options_list_active_students_with_a_label(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create(['student_code' => 'HIT-2026-50010', 'name' => 'Farhana Akter', 'phone' => '01712345678']);
        Student::factory()->create(['name' => 'Babul Mia']);
        Student::factory()->inactive()->create(['name' => 'Farhana Inactive']);
        Student::factory()->create(['name' => 'Farhana Deleted'])->delete();

        $this->assertApiSuccess($this->getJson('/api/v1/students/options?search=farhana'))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0', [
                'id' => $student->id,
                'label' => 'HIT-2026-50010 · Farhana Akter · 01712345678',
                'student_code' => 'HIT-2026-50010',
                'name' => 'Farhana Akter',
                'phone' => '01712345678',
                'email' => $student->email,
            ]);

        $this->assertSame(['Babul Mia', 'Farhana Akter'], array_column($this->getJson('/api/v1/students/options')->json('data'), 'name'));
    }

    public function test_options_are_capped_at_twenty(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->count(22)->create();

        $this->assertApiSuccess($this->getJson('/api/v1/students/options'))->assertJsonCount(20, 'data');
    }

    public function test_options_are_available_to_enrollment_staff_only(): void
    {
        $this->actingAsUserWithPermissions(['enrollments.create']);
        $this->assertApiSuccess($this->getJson('/api/v1/students/options'));

        $this->actingAsRole('Employee');
        $this->assertApiError($this->getJson('/api/v1/students/options'), 403);

        $this->actingAsRole('Admission Officer');
        $this->assertApiError($this->getJson('/api/v1/students/options?search='.str_repeat('a', 101)), 422)
            ->assertJsonValidationErrors('search');
    }

    public function test_xlsx_export_uses_the_list_filters(): void
    {
        $this->actingAsRole('Admission Officer');
        $history = $this->studentWithHistory(['student_code' => 'HIT-2026-50001', 'name' => 'Rahim Uddin', 'phone' => '01711223344']);
        Student::factory()->inactive()->create(['student_code' => 'HIT-2026-50002']);

        $response = $this->get('/api/v1/students/export?format=xlsx&filter[status]=active');

        $response->assertOk();
        $this->assertSame('attachment; filename=students-20261203-100000.xlsx', $response->headers->get('Content-Disposition'));

        $sheet = $this->sheet($response->baseResponse);
        $this->assertSame(
            ['Student ID', 'Name', "Father's Name", 'Phone', 'Email', 'Gender', 'Registered On', 'Status', 'Enrollments', 'Active', 'Total Due'],
            $sheet->rangeToArray('A1:K1')[0],
        );
        $this->assertSame(2, $sheet->getHighestRow());
        $this->assertSame('HIT-2026-50001', $sheet->getCell('A2')->getValue());
        $this->assertSame('Rahim Uddin', $sheet->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('D2')->getDataType());
        $this->assertSame('01711223344', $sheet->getCell('D2')->getValue());
        $this->assertSame($history['student']->gender->label(), $sheet->getCell('F2')->getValue());
        $this->assertSame('Active', $sheet->getCell('H2')->getValue());
        $this->assertSame(4, $sheet->getCell('I2')->getValue());
        $this->assertSame(2, $sheet->getCell('J2')->getValue());
        $this->assertSame('8,500.50', $sheet->getCell('K2')->getFormattedValue());
    }

    public function test_pdf_export_lists_filters_and_the_total_due(): void
    {
        $this->actingAsRole('Admission Officer');
        $this->studentWithHistory(['student_code' => 'HIT-2026-50001']);
        $this->studentOwing('4000.00', '1500.25', ['student_code' => 'HIT-2026-50002']);
        Student::factory()->create(['student_code' => 'HIT-2026-50003']);

        $report = [];
        View::composer('pdf.generic-report', function ($view) use (&$report): void {
            $report = $view->getData();
        });

        $response = $this->get('/api/v1/students/export?format=pdf&filter[has_due]=1&search=HIT-2026&sort=student_code');

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=students-20261203-100000.pdf', $response->headers->get('Content-Disposition'));
        $this->assertSame('Students', $report['title']);
        $this->assertSame(2, $report['recordCount']);
        $this->assertSame('HIT-2026-50001', $report['rows'][0][0]);
        $this->assertSame('BDT 8,500.50', $report['rows'][0][10]);
        $this->assertSame('BDT 2,499.75', $report['rows'][1][10]);
        $this->assertSame(['Dues' => 'With outstanding dues', 'Search' => 'HIT-2026'], $report['filters']);
        $this->assertSame([
            ['label' => 'Students', 'value' => '2', 'emphasis' => false],
            ['label' => 'Total due', 'value' => 'BDT 11,000.25', 'emphasis' => true],
        ], $report['summary']);
    }

    public function test_export_filter_labels(): void
    {
        $this->actingAsRole('Admission Officer');
        $history = $this->studentWithHistory();

        $report = [];
        View::composer('pdf.generic-report', function ($view) use (&$report): void {
            $report = $view->getData();
        });

        $query = http_build_query(['format' => 'pdf', 'filter' => [
            'status' => 'active,suspended',
            'gender' => 'female',
            'registration_from' => '2026-01-01',
            'registration_to' => '2026-12-31',
            'course_id' => (string) $history['courseA']->id,
            'batch_id' => (string) $history['batch']->id,
            'has_due' => '0',
        ]]);
        $this->get('/api/v1/students/export?'.$query)->assertOk();

        $this->assertSame([
            'Status' => 'Active, Suspended',
            'Gender' => 'Female',
            'Registered from' => '01 Jan 2026',
            'Registered to' => '31 Dec 2026',
            'Course' => 'WEB-1001 · Laravel & PHP Web Application Development',
            'Batch' => 'B26-1001 · Evening Batch 1001',
            'Dues' => 'No outstanding dues',
        ], $report['filters']);
    }

    public function test_export_validation_and_permissions(): void
    {
        $this->actingAsRole('Admission Officer');
        $this->assertApiError($this->getJson('/api/v1/students/export?format=csv'), 422)
            ->assertJsonValidationErrors('format');

        $this->actingAsRole('Course Coordinator');
        $this->assertApiError($this->getJson('/api/v1/students/export?format=xlsx'), 403);
    }

    public function test_export_requires_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/students/export?format=xlsx'), 401);
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function sheet(mixed $response): Worksheet
    {
        $this->assertInstanceOf(BinaryFileResponse::class, $response);

        return IOFactory::load($response->getFile()->getPathname())->getActiveSheet();
    }
}
