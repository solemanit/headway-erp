<?php

namespace Tests\Feature\Api\V1\Students;

use App\Models\Student;
use App\Services\Students\StudentRegistrationFormService;
use App\Services\Students\StudentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Feature\Api\V1\Students\Concerns\BuildsStudentHistory;
use Tests\TestCase;

class StudentRegistrationFormTest extends TestCase
{
    use BuildsStudentHistory, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
    }

    /** @return array<string, mixed> */
    private function studentAttributes(): array
    {
        return [
            'student_code' => 'HIT-2026-50001',
            'name' => 'Nusrat Jahan',
            'father_name' => 'Mohammad Ali',
            'mother_name' => 'Salma Begum',
            'phone' => '01712345678',
            'alt_phone' => null,
            'email' => 'nusrat.jahan@example.com',
            'date_of_birth' => '2003-04-18',
            'present_address' => 'House 7, Road 2, Uttara Sector 4, Dhaka 1230',
            'permanent_address' => 'Village Kashipur, Barishal Sadar, Barishal',
            'emergency_contact_name' => 'Mohammad Ali',
            'emergency_contact_phone' => '01811112222',
            'emergency_contact_relation' => 'Father',
            'registration_date' => '2026-08-25',
        ];
    }

    private function photoPath(): string
    {
        return UploadedFile::fake()->image('nusrat.jpg', 300, 380)->store(StudentService::photoDirectory(), 'local');
    }

    public function test_registration_form_is_rendered_inline(): void
    {
        $this->actingAsRole('Admission Officer');
        $h = $this->studentWithHistory($this->studentAttributes());
        $h['student']->forceFill(['photo_path' => $this->photoPath()])->saveQuietly();

        $captured = [];
        View::composer(StudentRegistrationFormService::VIEW, function ($view) use (&$captured): void {
            $captured = $view->getData();
        });

        $response = $this->get("/api/v1/students/{$h['student']->id}/registration-pdf");

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('inline; filename=registration-form-HIT-2026-50001.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());

        $this->assertSame('Student Registration Form', $captured['title']);
        $this->assertTrue($captured['student']->is($h['student']));
        $this->assertStringStartsWith('data:image/jpeg;base64,', (string) $captured['photo']);
        $this->assertSame(
            [$h['enrollmentC']->id, $h['enrollmentA']->id, $h['enrollmentB']->id, $h['enrollmentD']->id],
            $captured['enrollments']->pluck('id')->all(),
        );
    }

    public function test_registration_form_can_be_downloaded(): void
    {
        $this->actingAsRole('Course Coordinator');
        $student = Student::factory()->create(['student_code' => 'HIT-2026-50002']);

        $response = $this->get("/api/v1/students/{$student->id}/registration-pdf?download=1");

        $response->assertOk();
        $this->assertSame('attachment; filename=registration-form-HIT-2026-50002.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_registration_form_content(): void
    {
        $h = $this->studentWithHistory($this->studentAttributes());
        $service = app(StudentRegistrationFormService::class);

        $html = view(StudentRegistrationFormService::VIEW, $service->viewData($h['student']))->render();

        foreach ([
            'Student Registration Form',
            'HIT-2026-50001',
            '25 Aug 2026',
            'Nusrat Jahan',
            'Mohammad Ali',
            'Salma Begum',
            '18 Apr 2003 (23 years)',
            '01712345678',
            'nusrat.jahan@example.com',
            'House 7, Road 2, Uttara Sector 4, Dhaka 1230',
            'Village Kashipur, Barishal Sadar, Barishal',
            '01811112222',
            'Father',
            'WEB-1001',
            'Laravel &amp; PHP Web Application Development',
            'Evening Batch 1001',
            $h['enrollmentA']->enrollment_no,
            '01 Sep 2026',
            'BDT 12,500.75',
            'BDT 7,000.00',
            'Pending Approval',
            'Cancelled',
            'Declaration',
            'Student&#039;s Signature',
            'Guardian&#039;s Signature',
            'Admission Officer',
            'Affix a recent',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        $this->assertStringNotContainsString('No course enrollments yet.', $html);
        $this->assertStringNotContainsString('<img src="data:', $html);
    }

    public function test_registration_form_without_enrollments_or_optional_details(): void
    {
        $student = Student::factory()->create([
            'alt_phone' => null, 'email' => null, 'date_of_birth' => null, 'present_address' => null,
            'emergency_contact_name' => null, 'emergency_contact_phone' => null, 'emergency_contact_relation' => null,
            'photo_path' => $this->photoPath(),
        ]);

        $html = view(StudentRegistrationFormService::VIEW, app(StudentRegistrationFormService::class)->viewData($student))->render();

        $this->assertStringContainsString('No course enrollments yet.', $html);
        $this->assertStringContainsString('<img src="data:image/jpeg;base64,', $html);
        $this->assertStringNotContainsString('Affix a recent', $html);
        $this->assertStringContainsString('—', $html);
    }

    public function test_photo_is_not_embedded_when_missing_or_not_an_image(): void
    {
        $service = app(StudentRegistrationFormService::class);

        $missing = Student::factory()->create(['photo_path' => 'student-photos/gone.jpg']);
        $this->assertNull($service->photoDataUri($missing));

        Storage::disk('local')->put('student-photos/notes.jpg', 'plain text, not an image');
        $notAnImage = Student::factory()->create(['photo_path' => 'student-photos/notes.jpg']);
        $this->assertNull($service->photoDataUri($notAnImage));

        $this->assertNull($service->photoDataUri(Student::factory()->create(['photo_path' => null])));
    }

    public function test_registration_form_requires_students_print(): void
    {
        $student = Student::factory()->create();
        $deleted = Student::factory()->create();
        $deleted->delete();

        $this->assertApiError($this->getJson("/api/v1/students/{$student->id}/registration-pdf"), 401);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson("/api/v1/students/{$student->id}/registration-pdf"), 403);

        $this->actingAsRole('Admission Officer');
        $this->assertApiError($this->getJson("/api/v1/students/{$deleted->id}/registration-pdf"), 404);
    }
}
