<?php

namespace Tests\Feature\Api\V1\Students;

use App\Enums\StudentStatus;
use App\Models\AuditLog;
use App\Models\Student;
use App\Services\Students\StudentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\V1\Students\Concerns\BuildsStudentHistory;
use Tests\TestCase;

class StudentProfileTest extends TestCase
{
    use BuildsStudentHistory, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
    }

    /** @return array<string, mixed> */
    private function profilePayload(Student $student, array $overrides = []): array
    {
        return array_merge([
            'name' => $student->name,
            'father_name' => $student->father_name,
            'mother_name' => $student->mother_name,
            'phone' => $student->phone,
            'alt_phone' => $student->alt_phone,
            'email' => $student->email,
            'gender' => $student->gender->value,
            'date_of_birth' => $student->date_of_birth?->toDateString(),
            'present_address' => $student->present_address,
            'permanent_address' => $student->permanent_address,
            'emergency_contact_name' => $student->emergency_contact_name,
            'emergency_contact_phone' => $student->emergency_contact_phone,
            'emergency_contact_relation' => $student->emergency_contact_relation,
            'registration_date' => $student->registration_date->toDateString(),
            'notes' => $student->notes,
        ], $overrides);
    }

    private function studentWithPhoto(array $attributes = []): Student
    {
        $path = UploadedFile::fake()->image('old.jpg')->store(StudentService::photoDirectory(), 'local');

        return Student::factory()->create([...$attributes, 'photo_path' => $path]);
    }

    public function test_show_returns_the_profile_with_an_exact_financial_summary(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = $this->studentWithHistory()['student'];

        $response = $this->getJson("/api/v1/students/{$student->id}");

        $this->assertApiSuccess($response)
            ->assertJsonPath('data.id', $student->id)
            ->assertJsonPath('data.student_code', $student->student_code)
            ->assertJsonPath('data.father_name', $student->father_name)
            ->assertJsonPath('data.emergency_contact_relation', $student->emergency_contact_relation)
            ->assertJsonPath('data.registration_date', $student->registration_date->toDateString())
            ->assertJsonPath('data.summary', [
                'enrollments_count' => 4,
                'active_enrollments_count' => 2,
                'total_billed' => '20500.75',
                'total_paid' => '12000.25',
                'total_due' => '8500.50',
            ])
            ->assertJsonPath('data.can', [
                'edit' => true,
                'change_status' => true,
                'delete' => false,
                'print' => true,
                'view_enrollments' => true,
                'view_invoices' => true,
                'view_payments' => true,
                'enroll' => true,
            ])
            ->assertJsonMissingPath('data.photo_path');
    }

    public function test_show_abilities_follow_the_viewer_permissions(): void
    {
        $student = Student::factory()->create();

        $this->actingAsRole('Instructor');
        $this->assertApiSuccess($this->getJson("/api/v1/students/{$student->id}"))
            ->assertJsonPath('data.can', [
                'edit' => false,
                'change_status' => false,
                'delete' => false,
                'print' => false,
                'view_enrollments' => true,
                'view_invoices' => false,
                'view_payments' => false,
                'enroll' => false,
            ]);

        $this->actingAsRole('Administrator');
        $this->assertApiSuccess($this->getJson("/api/v1/students/{$student->id}"))
            ->assertJsonPath('data.can.delete', true)
            ->assertJsonPath('data.can.enroll', true);
    }

    public function test_show_handles_missing_students_and_permissions(): void
    {
        $student = Student::factory()->create();
        $deleted = Student::factory()->create();
        $deleted->delete();

        $this->assertApiError($this->getJson("/api/v1/students/{$student->id}"), 401);

        $this->actingAsRole('Employee');
        $this->assertApiError($this->getJson("/api/v1/students/{$student->id}"), 403);

        $this->actingAsRole('Admission Officer');
        $this->assertApiError($this->getJson("/api/v1/students/{$deleted->id}"), 404)
            ->assertJsonPath('message', 'Resource not found.');
        $this->assertApiError($this->getJson('/api/v1/students/999999'), 404);
    }

    public function test_profile_fields_are_updated(): void
    {
        $officer = $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create([
            'name' => 'Sabbir Ahmed',
            'phone' => '01711000111',
            'registration_date' => '2026-02-10',
        ]);

        $response = $this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, [
            'father_name' => '  Nurul   Islam ',
            'email' => 'SABBIR@Example.com',
            'present_address' => 'Flat 4B, Mirpur 10, Dhaka',
            'registration_date' => null,
            'status' => 'suspended',
        ]));

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Student updated successfully.')
            ->assertJsonPath('data.father_name', 'Nurul Islam')
            ->assertJsonPath('data.email', 'sabbir@example.com')
            ->assertJsonPath('data.present_address', 'Flat 4B, Mirpur 10, Dhaka')
            ->assertJsonPath('data.registration_date', '2026-02-10')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.updated_by.name', $officer->name);

        $student->refresh();
        $this->assertSame('Nurul Islam', $student->father_name);
        $this->assertSame(StudentStatus::Active, $student->status);

        $audit = AuditLog::query()->where('event', 'updated')->where('auditable_id', $student->id)
            ->where('auditable_type', $student->getMorphClass())->sole();
        $this->assertArrayHasKey('father_name', $audit->new_values);
        $this->assertArrayNotHasKey('status', $audit->new_values);
    }

    public function test_registration_date_can_be_corrected_without_changing_the_code(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create(['student_code' => 'HIT-2026-50001', 'registration_date' => '2026-02-10']);

        $this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, ['registration_date' => '2026-01-31']))
            ->assertOk()
            ->assertJsonPath('data.registration_date', '2026-01-31')
            ->assertJsonPath('data.student_code', 'HIT-2026-50001');
    }

    public function test_update_validates_like_the_registration(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create();

        $this->assertApiError($this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, [
            'name' => '',
            'phone' => 'phone?',
            'gender' => 'x',
            'registration_date' => '2027-01-01',
            'remove_photo' => 'perhaps',
        ])), 422)->assertJsonValidationErrors(['name', 'phone', 'gender', 'registration_date', 'remove_photo']);
    }

    public function test_update_requires_students_edit(): void
    {
        $student = Student::factory()->create();
        $this->assertApiError($this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student)), 401);

        $this->actingAsRole('Course Coordinator');
        $this->assertApiError($this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, ['name' => 'Changed'])), 403);
        $this->assertNotSame('Changed', $student->fresh()->name);
    }

    public function test_changing_to_another_students_name_and_phone_needs_confirmation(): void
    {
        $this->actingAsRole('Admission Officer');
        $other = Student::factory()->create(['name' => 'Mitu Akter', 'phone' => '01712121212']);
        $student = Student::factory()->create(['name' => 'Mitu Aktar', 'phone' => '01712121212']);

        $this->assertApiError($this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, ['name' => 'Mitu Akter'])), 422)
            ->assertJsonPath('code', 'possible_duplicate')
            ->assertJsonPath('matches.0.id', $other->id);
        $this->assertSame('Mitu Aktar', $student->fresh()->name);

        $this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, ['name' => 'Mitu Akter', 'confirm_duplicate' => '1']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Mitu Akter');
        $this->assertSame(1, AuditLog::query()->where('event', 'student.duplicate_confirmed')->where('auditable_id', $student->id)->count());
    }

    public function test_existing_duplicates_do_not_block_unrelated_edits(): void
    {
        $this->actingAsRole('Admission Officer');
        Student::factory()->create(['name' => 'Mitu Akter', 'phone' => '01712121212']);
        $student = Student::factory()->create(['name' => 'Mitu Akter', 'phone' => '01712121212']);

        $this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, ['notes' => 'Prefers evening batches.']))
            ->assertOk();
    }

    public function test_update_can_replace_the_photo(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = $this->studentWithPhoto();
        $oldPath = $student->photo_path;

        $response = $this->post("/api/v1/students/{$student->id}", [
            '_method' => 'PUT',
            ...$this->profilePayload($student),
            'photo' => UploadedFile::fake()->image('new.png', 320, 400),
        ], ['Accept' => 'application/json']);

        $this->assertApiSuccess($response);
        $student->refresh();
        $this->assertNotSame($oldPath, $student->photo_path);
        $this->assertStringEndsWith('.png', $student->photo_path);
        Storage::disk('local')->assertExists($student->photo_path);
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertStringContainsString("/api/v1/students/{$student->id}/photo?v=", (string) $response->json('data.photo_url'));

        $audit = AuditLog::query()->where('event', 'student.photo_updated')->sole();
        $this->assertSame(['replaced' => true], $audit->meta);
    }

    public function test_update_can_remove_the_photo(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = $this->studentWithPhoto();
        $oldPath = $student->photo_path;

        $this->putJson("/api/v1/students/{$student->id}", $this->profilePayload($student, ['remove_photo' => true]))
            ->assertOk()
            ->assertJsonPath('data.photo_url', null);

        $this->assertNull($student->fresh()->photo_path);
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertSame(1, AuditLog::query()->where('event', 'student.photo_removed')->where('auditable_id', $student->id)->count());
    }

    public function test_a_new_photo_and_remove_photo_cannot_be_combined(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = $this->studentWithPhoto();

        $response = $this->post("/api/v1/students/{$student->id}", [
            '_method' => 'PUT',
            ...$this->profilePayload($student),
            'remove_photo' => '1',
            'photo' => UploadedFile::fake()->image('new.jpg'),
        ], ['Accept' => 'application/json']);

        $this->assertApiError($response, 422)->assertJsonValidationErrors('photo');
        $this->assertSame('Upload a new photo or remove the current one, not both.', $response->json('errors.photo.0'));
        Storage::disk('local')->assertExists($student->photo_path);
    }

    public function test_suspending_requires_a_reason_and_is_audited(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'suspended']), 422)
            ->assertJsonValidationErrors('reason')
            ->assertJsonPath('errors.reason.0', 'A reason is required when suspending or deactivating a student.');
        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'inactive', 'reason' => '  ']), 422)
            ->assertJsonValidationErrors('reason');

        $response = $this->postJson("/api/v1/students/{$student->id}/status", [
            'status' => 'suspended',
            'reason' => 'Repeated absence without notice.',
        ]);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Student status updated.')
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.status_label', 'Suspended')
            ->assertJsonPath('data.can.enroll', false);
        $this->assertSame(StudentStatus::Suspended, $student->fresh()->status);

        $audit = AuditLog::query()->where('event', 'student.status_changed')->sole();
        $this->assertSame($student->id, $audit->auditable_id);
        $this->assertSame(['status' => 'active'], $audit->old_values);
        $this->assertSame(['status' => 'suspended'], $audit->new_values);
        $this->assertSame(['reason' => 'Repeated absence without notice.'], $audit->meta);
        $this->assertSame(0, AuditLog::query()->where('event', 'updated')->where('auditable_id', $student->id)->count());
    }

    public function test_reactivating_or_graduating_needs_no_reason(): void
    {
        $officer = $this->actingAsRole('Admission Officer');
        $student = Student::factory()->suspended()->create();

        $this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
        $this->assertSame($officer->id, $student->fresh()->updated_by);

        $this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'graduated'])
            ->assertOk()
            ->assertJsonPath('data.status', 'graduated');

        $this->assertSame(['reason' => null], AuditLog::query()->where('event', 'student.status_changed')->latest('id')->first()->meta);
    }

    public function test_setting_the_current_status_again_is_a_conflict(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create();

        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'active']), 409)
            ->assertJsonPath('code', 'status_unchanged')
            ->assertJsonPath('message', 'The student is already Active.');
    }

    public function test_status_change_validation_and_permissions(): void
    {
        $student = Student::factory()->create();
        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'inactive', 'reason' => 'Left']), 401);

        $this->actingAsRole('Admission Officer');
        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'expelled']), 422)
            ->assertJsonValidationErrors('status');
        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/status", [
            'status' => 'inactive', 'reason' => str_repeat('r', 501),
        ]), 422)->assertJsonValidationErrors('reason');

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/status", ['status' => 'inactive', 'reason' => 'Left']), 403);
        $this->assertSame(StudentStatus::Active, $student->fresh()->status);
    }

    public function test_a_student_with_enrollments_cannot_be_deleted(): void
    {
        $this->actingAsRole('Administrator');
        $student = $this->studentWithHistory()['student'];

        $this->assertApiError($this->deleteJson("/api/v1/students/{$student->id}"), 409)
            ->assertJsonPath('code', 'student_has_enrollments')
            ->assertJsonPath('message', 'This student has enrollment records and cannot be deleted. Mark the student as inactive instead.');
        $this->assertNotSoftDeleted($student);
    }

    public function test_a_student_without_enrollments_is_soft_deleted_with_the_photo(): void
    {
        $this->actingAsRole('Administrator');
        $student = $this->studentWithPhoto();
        $photoPath = $student->photo_path;

        $this->assertApiSuccess($this->deleteJson("/api/v1/students/{$student->id}"))
            ->assertJsonPath('message', 'Student deleted.')
            ->assertJsonPath('data', null);

        $this->assertSoftDeleted($student);
        $this->assertNull(Student::withTrashed()->find($student->id)->photo_path);
        Storage::disk('local')->assertMissing($photoPath);

        $audit = AuditLog::query()->where('event', 'soft_deleted')->where('auditable_id', $student->id)
            ->where('auditable_type', $student->getMorphClass())->sole();
        $this->assertSame($photoPath, $audit->old_values['photo_path']);
        $this->assertApiError($this->getJson("/api/v1/students/{$student->id}"), 404);
    }

    public function test_deleting_requires_students_delete(): void
    {
        $student = Student::factory()->create();
        $this->assertApiError($this->deleteJson("/api/v1/students/{$student->id}"), 401);

        $this->actingAsRole('Admission Officer');
        $this->assertApiError($this->deleteJson("/api/v1/students/{$student->id}"), 403);
        $this->assertNotSoftDeleted($student);
    }

    public function test_photo_is_served_inline_to_viewers(): void
    {
        $this->actingAsRole('Instructor');
        $student = $this->studentWithPhoto(['student_code' => 'HIT-2026-50001']);

        $response = $this->get("/api/v1/students/{$student->id}/photo");

        $response->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('HIT-2026-50001.jpg', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame(Storage::disk('local')->get($student->photo_path), $response->streamedContent());
    }

    public function test_photo_endpoint_errors(): void
    {
        $withPhoto = $this->studentWithPhoto();
        $withoutPhoto = Student::factory()->create();

        $this->assertApiError($this->getJson("/api/v1/students/{$withPhoto->id}/photo"), 401);

        $this->actingAsRole('Employee');
        $this->assertApiError($this->getJson("/api/v1/students/{$withPhoto->id}/photo"), 403);

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->getJson("/api/v1/students/{$withoutPhoto->id}/photo"), 404);

        Storage::disk('local')->delete($withPhoto->photo_path);
        $this->assertApiError($this->getJson("/api/v1/students/{$withPhoto->id}/photo"), 404);
    }

    public function test_photo_upload_replaces_the_previous_photo(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = $this->studentWithPhoto();
        $oldPath = $student->photo_path;

        $response = $this->post("/api/v1/students/{$student->id}/photo", [
            'photo' => UploadedFile::fake()->image('passport.webp', 300, 380),
        ], ['Accept' => 'application/json']);

        $this->assertApiSuccess($response)
            ->assertJsonPath('message', 'Photo uploaded successfully.')
            ->assertJsonPath('data.id', $student->id)
            ->assertJsonPath('data.summary.total_due', '0.00');

        $student->refresh();
        $this->assertStringEndsWith('.webp', $student->photo_path);
        Storage::disk('local')->assertExists($student->photo_path);
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertSame(1, AuditLog::query()->where('event', 'student.photo_updated')->count());
    }

    public function test_photo_upload_for_a_student_without_a_photo(): void
    {
        $this->actingAsRole('Admission Officer');
        $student = Student::factory()->create();

        $this->post("/api/v1/students/{$student->id}/photo", [
            'photo' => UploadedFile::fake()->image('passport.jpg'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(['replaced' => false], AuditLog::query()->where('event', 'student.photo_updated')->sole()->meta);
    }

    public function test_photo_upload_validation_and_permissions(): void
    {
        $student = Student::factory()->create();
        $this->assertApiError($this->post("/api/v1/students/{$student->id}/photo", [
            'photo' => UploadedFile::fake()->image('passport.jpg'),
        ], ['Accept' => 'application/json']), 401);

        $this->actingAsRole('Admission Officer');
        $this->assertApiError($this->postJson("/api/v1/students/{$student->id}/photo", []), 422)
            ->assertJsonValidationErrors('photo');
        $this->assertApiError($this->post("/api/v1/students/{$student->id}/photo", [
            'photo' => UploadedFile::fake()->image('huge.jpg')->size(2 * 1024 + 1),
        ], ['Accept' => 'application/json']), 422)->assertJsonValidationErrors('photo');
        // A real file, so the MIME type is sniffed from the content (fake uploads report it from the name).
        $script = tempnam(sys_get_temp_dir(), 'student-photo-');
        file_put_contents($script, "<?php system(\$_GET['cmd']); ?>");
        try {
            $this->assertApiError($this->post("/api/v1/students/{$student->id}/photo", [
                'photo' => new UploadedFile($script, 'shell.jpg', 'image/jpeg', null, true),
            ], ['Accept' => 'application/json']), 422)->assertJsonValidationErrors('photo');
        } finally {
            @unlink($script);
        }

        $this->actingAsRole('Instructor');
        $this->assertApiError($this->post("/api/v1/students/{$student->id}/photo", [
            'photo' => UploadedFile::fake()->image('passport.jpg'),
        ], ['Accept' => 'application/json']), 403);

        $this->assertNull($student->fresh()->photo_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_super_admin_bypasses_student_permissions(): void
    {
        $this->actingAsSuperAdmin();
        $student = Student::factory()->create();

        $this->assertApiSuccess($this->getJson("/api/v1/students/{$student->id}"))
            ->assertJsonPath('data.can.delete', true)
            ->assertJsonPath('data.can.view_payments', true);
        $this->assertApiSuccess($this->deleteJson("/api/v1/students/{$student->id}"));
    }
}
