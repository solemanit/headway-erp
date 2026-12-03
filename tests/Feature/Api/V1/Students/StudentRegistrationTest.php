<?php

namespace Tests\Feature\Api\V1\Students;

use App\Models\AuditLog;
use App\Models\Student;
use App\Services\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => '  Rahim   Uddin ',
            'father_name' => 'Abdul  Karim',
            'mother_name' => 'Rokeya Begum',
            'phone' => '01711-223344',
            'alt_phone' => '01811 223344',
            'email' => ' Rahim.Uddin@Example.COM ',
            'gender' => 'male',
            'date_of_birth' => '2002-05-14',
            'present_address' => 'House 12, Road 5, Dhanmondi, Dhaka 1205',
            'permanent_address' => 'Village Charpara, Mymensingh Sadar, Mymensingh',
            'emergency_contact_name' => 'Abdul Karim',
            'emergency_contact_phone' => '01911-223344',
            'emergency_contact_relation' => 'Father',
            'notes' => 'Referred by an alumnus.',
        ], $overrides);
    }

    public function test_admission_officer_registers_a_student_with_defaults(): void
    {
        $officer = $this->actingAsRole('Admission Officer');

        $response = $this->postJson('/api/v1/students', $this->payload());

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('message', 'Student registered successfully.')
            ->assertJsonPath('data.student_code', 'HIT-2026-00001')
            ->assertJsonPath('data.name', 'Rahim Uddin')
            ->assertJsonPath('data.father_name', 'Abdul Karim')
            ->assertJsonPath('data.phone', '01711-223344')
            ->assertJsonPath('data.alt_phone', '01811 223344')
            ->assertJsonPath('data.email', 'rahim.uddin@example.com')
            ->assertJsonPath('data.gender', 'male')
            ->assertJsonPath('data.gender_label', 'Male')
            ->assertJsonPath('data.date_of_birth', '2002-05-14')
            ->assertJsonPath('data.age', 24)
            ->assertJsonPath('data.registration_date', '2026-12-03')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.status_label', 'Active')
            ->assertJsonPath('data.photo_url', null)
            ->assertJsonPath('data.created_by.name', $officer->name)
            ->assertJsonPath('data.summary', [
                'enrollments_count' => 0,
                'active_enrollments_count' => 0,
                'total_billed' => '0.00',
                'total_paid' => '0.00',
                'total_due' => '0.00',
            ])
            ->assertJsonPath('data.can.edit', true)
            ->assertJsonPath('data.can.delete', false)
            ->assertJsonPath('data.can.enroll', true);

        $student = Student::query()->sole();
        $this->assertSame('HIT-2026-00001', $student->student_code);
        $this->assertSame($officer->id, $student->created_by);
        $this->assertSame('2026-12-03', $student->registration_date->toDateString());
        $this->assertSame('Referred by an alumnus.', $student->notes);
        $this->assertSame(1, AuditLog::query()->where('event', 'created')->where('auditable_id', $student->id)
            ->where('auditable_type', $student->getMorphClass())->count());
    }

    public function test_student_codes_are_sequential_per_registration_year(): void
    {
        $this->actingAsRole('Admission Officer');

        $this->postJson('/api/v1/students', $this->payload(['phone' => '01711000001']))->assertCreated()
            ->assertJsonPath('data.student_code', 'HIT-2026-00001');
        $this->postJson('/api/v1/students', $this->payload(['phone' => '01711000002', 'registration_date' => '2025-11-20']))->assertCreated()
            ->assertJsonPath('data.student_code', 'HIT-2025-00001')
            ->assertJsonPath('data.registration_date', '2025-11-20');
        $this->postJson('/api/v1/students', $this->payload(['phone' => '01711000003']))->assertCreated()
            ->assertJsonPath('data.student_code', 'HIT-2026-00002');
    }

    public function test_student_code_prefix_comes_from_settings(): void
    {
        $this->actingAsRole('Admission Officer');
        app(SettingsService::class)->set('student_id_prefix', 'HWT');

        $this->postJson('/api/v1/students', $this->payload())->assertCreated()
            ->assertJsonPath('data.student_code', 'HWT-2026-00001');
    }

    public function test_status_can_be_set_on_registration(): void
    {
        $this->actingAsRole('Admission Officer');

        $this->postJson('/api/v1/students', $this->payload(['status' => 'graduated']))->assertCreated()
            ->assertJsonPath('data.status', 'graduated')
            ->assertJsonPath('data.can.enroll', false);
    }

    public function test_optional_fields_may_be_blank(): void
    {
        $this->actingAsRole('Admission Officer');

        $response = $this->postJson('/api/v1/students', $this->payload([
            'alt_phone' => '', 'email' => null, 'date_of_birth' => null, 'present_address' => '',
            'permanent_address' => null, 'emergency_contact_name' => null, 'emergency_contact_phone' => null,
            'emergency_contact_relation' => null, 'notes' => null,
        ]));

        $this->assertApiSuccess($response, 201)
            ->assertJsonPath('data.alt_phone', null)
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.date_of_birth', null)
            ->assertJsonPath('data.age', null)
            ->assertJsonPath('data.present_address', null)
            ->assertJsonPath('data.emergency_contact_phone', null);
    }

    public function test_registration_with_a_photo_stores_a_private_file(): void
    {
        $this->actingAsRole('Admission Officer');

        $response = $this->post('/api/v1/students', $this->payload([
            'photo' => UploadedFile::fake()->image('rahim.jpg', 300, 380),
        ]), ['Accept' => 'application/json']);

        $this->assertApiSuccess($response, 201);
        $student = Student::query()->sole();

        $this->assertNotNull($student->photo_path);
        $this->assertStringStartsWith('student-photos/', $student->photo_path);
        Storage::disk('local')->assertExists($student->photo_path);
        Storage::disk('public')->assertMissing($student->photo_path);

        $photoUrl = (string) $response->json('data.photo_url');
        $this->assertStringContainsString("/api/v1/students/{$student->id}/photo?v=", $photoUrl);
        $this->assertStringNotContainsString($student->photo_path, $photoUrl);
    }

    public function test_an_invalid_photo_is_rejected_and_nothing_is_stored(): void
    {
        $this->actingAsRole('Admission Officer');

        $response = $this->post('/api/v1/students', $this->payload([
            'photo' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
        ]), ['Accept' => 'application/json']);

        $this->assertApiError($response, 422)->assertJsonValidationErrors('photo');
        $this->assertSame('The photo must be a JPG, PNG or WebP image.', $response->json('errors.photo.0'));
        $this->assertSame(0, Student::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_required_fields_and_formats_are_validated(): void
    {
        $this->actingAsRole('Admission Officer');

        $response = $this->postJson('/api/v1/students', [
            'phone' => 'call me',
            'alt_phone' => '12',
            'email' => 'not-an-email',
            'gender' => 'unknown',
            'date_of_birth' => '2026-12-03',
            'registration_date' => '2026-12-04',
            'status' => 'expelled',
            'emergency_contact_name' => 'Abdul Karim',
            'notes' => str_repeat('x', 2001),
            'confirm_duplicate' => 'maybe',
        ]);

        $this->assertApiError($response, 422)->assertJsonValidationErrors([
            'name', 'father_name', 'mother_name', 'phone', 'alt_phone', 'email', 'gender', 'date_of_birth',
            'registration_date', 'status', 'emergency_contact_phone', 'notes', 'confirm_duplicate',
        ]);
        $this->assertSame('The date of birth must be a date before today.', $response->json('errors.date_of_birth.0'));
        $this->assertSame('The registration date cannot be in the future.', $response->json('errors.registration_date.0'));
        $this->assertSame(
            'The emergency contact phone is required when an emergency contact name is given.',
            $response->json('errors.emergency_contact_phone.0'),
        );
        $this->assertStringContainsString('may only contain digits', $response->json('errors.phone.0'));
        $this->assertSame(0, Student::query()->count());
    }

    public function test_wrongly_formatted_dates_are_rejected(): void
    {
        $this->actingAsRole('Admission Officer');

        $this->assertApiError($this->postJson('/api/v1/students', $this->payload([
            'date_of_birth' => '14/05/2002',
            'registration_date' => '2026-02-30',
        ])), 422)->assertJsonValidationErrors(['date_of_birth', 'registration_date']);
    }

    public function test_same_name_and_phone_is_blocked_as_a_possible_duplicate(): void
    {
        $this->actingAsRole('Admission Officer');
        $existing = Student::factory()->create([
            'name' => 'Rahim Uddin',
            'phone' => '01711223344',
            'student_code' => 'HIT-2026-50001',
            'registration_date' => '2026-06-01',
        ]);

        $response = $this->postJson('/api/v1/students', $this->payload([
            'name' => 'RAHIM  uddin',
            'phone' => '+880 1711-223344',
        ]));

        $this->assertApiError($response, 422)
            ->assertJsonPath('code', 'possible_duplicate')
            ->assertJsonValidationErrors('phone')
            ->assertJsonCount(1, 'matches')
            ->assertJsonPath('matches.0.id', $existing->id)
            ->assertJsonPath('matches.0.student_code', 'HIT-2026-50001')
            ->assertJsonPath('matches.0.name', 'Rahim Uddin')
            ->assertJsonPath('matches.0.registration_date', '2026-06-01')
            ->assertJsonPath('matches.0.matched_on', ['phone', 'name'])
            ->assertJsonPath('matches.0.is_strong', true);
        $this->assertStringContainsString('same name and phone number', (string) $response->json('message'));
        $this->assertSame(1, Student::query()->count());
    }

    public function test_a_confirmed_duplicate_is_registered_and_audited(): void
    {
        $this->actingAsRole('Admission Officer');
        $existing = Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01711223344', 'student_code' => 'HIT-2026-50001']);

        $response = $this->postJson('/api/v1/students', $this->payload(['confirm_duplicate' => true]));

        $this->assertApiSuccess($response, 201)->assertJsonPath('data.student_code', 'HIT-2026-00001');
        $student = Student::query()->where('student_code', 'HIT-2026-00001')->sole();

        $audit = AuditLog::query()->where('event', 'student.duplicate_confirmed')->sole();
        $this->assertSame($student->id, $audit->auditable_id);
        $this->assertSame(['matches' => [['id' => $existing->id, 'student_code' => 'HIT-2026-50001']]], $audit->meta);
    }

    public function test_a_shared_phone_with_a_different_name_is_not_a_duplicate(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->create(['name' => 'Karima Uddin', 'phone' => '01711223344']);

        $this->postJson('/api/v1/students', $this->payload())->assertCreated();

        $this->assertSame(2, Student::query()->count());
        $this->assertSame(0, AuditLog::query()->where('event', 'student.duplicate_confirmed')->count());
    }

    public function test_deleted_students_are_not_duplicates(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01711223344'])->delete();

        $this->postJson('/api/v1/students', $this->payload())->assertCreated();
    }

    public function test_registration_requires_students_create(): void
    {
        $this->actingAsRole('Instructor');

        $this->assertApiError($this->postJson('/api/v1/students', $this->payload()), 403);
        $this->assertSame(0, Student::query()->count());
    }

    public function test_registration_requires_authentication(): void
    {
        $this->assertApiError($this->postJson('/api/v1/students', $this->payload()), 401)
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_check_duplicate_reports_phone_email_and_name_matches(): void
    {
        $this->actingAsRole('Admission Officer');
        $sameNameAndPhone = Student::factory()->create([
            'name' => 'Rahim Uddin', 'phone' => '8801711223344', 'email' => null, 'registration_date' => '2026-01-10',
        ]);
        $sameEmail = Student::factory()->create([
            'name' => 'R. Uddin', 'phone' => '01999888777', 'email' => 'Rahim.Uddin@Example.com', 'registration_date' => '2026-11-10',
        ]);
        $samePhoneOnly = Student::factory()->create([
            'name' => 'Karima Uddin', 'phone' => '01711 223344', 'email' => null, 'registration_date' => '2026-05-10',
        ]);
        Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01555000111', 'email' => null]);

        $response = $this->getJson('/api/v1/students/check-duplicate?'.http_build_query([
            'phone' => '01711-223344',
            'email' => 'rahim.uddin@example.com',
            'name' => 'rahim uddin',
        ]));

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.has_matches', true)
            ->assertJsonPath('data.requires_confirmation', true)
            ->assertJsonCount(3, 'data.matches')
            ->assertJsonPath('data.matches.0.id', $sameNameAndPhone->id)
            ->assertJsonPath('data.matches.0.matched_on', ['phone', 'name'])
            ->assertJsonPath('data.matches.0.is_strong', true)
            ->assertJsonPath('data.matches.1.id', $sameEmail->id)
            ->assertJsonPath('data.matches.1.matched_on', ['email'])
            ->assertJsonPath('data.matches.1.is_strong', false)
            ->assertJsonPath('data.matches.2.id', $samePhoneOnly->id)
            ->assertJsonPath('data.matches.2.matched_on', ['phone']);
    }

    public function test_check_duplicate_without_matches(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->create(['phone' => '01711223344']);

        $this->assertApiSuccess($this->getJson('/api/v1/students/check-duplicate?phone=01999000111'))
            ->assertJsonPath('data', ['has_matches' => false, 'requires_confirmation' => false, 'matches' => []]);
    }

    public function test_check_duplicate_can_exclude_the_student_being_edited(): void
    {
        $this->actingAsUserWithPermissions(['students.edit']);
        $student = Student::factory()->create(['name' => 'Rahim Uddin', 'phone' => '01711223344']);

        $this->assertApiSuccess($this->getJson("/api/v1/students/check-duplicate?phone=01711223344&name=Rahim+Uddin&exclude_id={$student->id}"))
            ->assertJsonPath('data.has_matches', false);
    }

    public function test_check_duplicate_needs_a_phone_or_an_email(): void
    {
        $this->actingAsRole('Admission Officer');

        $response = $this->getJson('/api/v1/students/check-duplicate?name=Rahim');

        $this->assertApiError($response, 422)->assertJsonValidationErrors(['phone', 'email']);
        $this->assertSame('Enter a phone number or an email address to check.', $response->json('errors.phone.0'));
    }

    public function test_check_duplicate_requires_students_create_or_edit(): void
    {
        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson('/api/v1/students/check-duplicate?phone=01711223344'), 403);

        $this->actingAsUserWithPermissions(['students.create']);
        $this->assertApiSuccess($this->getJson('/api/v1/students/check-duplicate?phone=01711223344'));
    }

    public function test_check_duplicate_requires_authentication(): void
    {
        $this->assertApiError($this->getJson('/api/v1/students/check-duplicate?phone=01711223344'), 401);
    }
}
