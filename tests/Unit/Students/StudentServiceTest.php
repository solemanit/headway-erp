<?php

namespace Tests\Unit\Students;

use App\Enums\StudentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Numbering\DocumentNumberService;
use App\Services\Students\StudentService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class StudentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
    }

    /** @return array<string, string|null> */
    private function data(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sharmin Sultana',
            'father_name' => 'Abdus Sattar',
            'mother_name' => 'Hasina Begum',
            'phone' => '01755667788',
            'alt_phone' => null,
            'email' => null,
            'gender' => 'female',
            'date_of_birth' => null,
            'present_address' => null,
            'permanent_address' => null,
            'emergency_contact_name' => null,
            'emergency_contact_phone' => null,
            'emergency_contact_relation' => null,
            'notes' => null,
            'registration_date' => null,
            'status' => null,
        ], $overrides);
    }

    public function test_register_applies_defaults_and_numbers_by_registration_year(): void
    {
        $service = app(StudentService::class);

        $today = $service->register($this->data());
        $backdated = $service->register($this->data(['phone' => '01755667789', 'registration_date' => '2025-06-30', 'status' => 'inactive']));

        $this->assertSame('HIT-2026-00001', $today->student_code);
        $this->assertSame('2026-12-03', $today->registration_date->toDateString());
        $this->assertSame(StudentStatus::Active, $today->status);
        $this->assertSame('HIT-2025-00001', $backdated->student_code);
        $this->assertSame(StudentStatus::Inactive, $backdated->status);
    }

    public function test_a_failed_registration_removes_the_stored_photo(): void
    {
        $this->mock(DocumentNumberService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('next')->once()->andThrow(new RuntimeException('Sequence unavailable.'));
        });

        try {
            app(StudentService::class)->register($this->data(), UploadedFile::fake()->image('photo.jpg'));
            $this->fail('The registration should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('Sequence unavailable.', $e->getMessage());
        }

        $this->assertSame(0, Student::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_failed_update_keeps_the_old_photo_and_discards_the_new_one(): void
    {
        $oldPath = UploadedFile::fake()->image('old.jpg')->store(StudentService::photoDirectory(), 'local');
        $student = Student::factory()->create(['photo_path' => $oldPath, 'name' => 'Sharmin Sultana', 'phone' => '01755667788']);
        Student::updating(function (): void {
            throw new RuntimeException('Database unavailable.');
        });

        try {
            app(StudentService::class)->update($student, $this->data(['notes' => 'Changed']), UploadedFile::fake()->image('new.jpg'));
            $this->fail('The update should have failed.');
        } catch (RuntimeException $e) {
            $this->assertSame('Database unavailable.', $e->getMessage());
        }

        $this->assertSame([$oldPath], Storage::disk('local')->allFiles());
        $this->assertSame($oldPath, Student::query()->whereKey($student->id)->value('photo_path'));
    }

    public function test_status_cannot_be_set_to_the_current_value(): void
    {
        $student = Student::factory()->suspended()->create();

        try {
            app(StudentService::class)->changeStatus($student, StudentStatus::Suspended, 'Again');
            $this->fail('Expected a conflict.');
        } catch (BusinessRuleException $e) {
            $this->assertSame(409, $e->status());
            $this->assertSame('status_unchanged', $e->errorCode());
            $this->assertSame('The student is already Suspended.', $e->getMessage());
        }
    }

    public function test_a_student_with_enrollments_keeps_the_photo_when_deletion_is_refused(): void
    {
        $path = UploadedFile::fake()->image('photo.jpg')->store(StudentService::photoDirectory(), 'local');
        $student = Student::factory()->create(['photo_path' => $path]);
        Enrollment::factory()->rejected()->for($student)->create();

        $this->expectException(BusinessRuleException::class);

        try {
            app(StudentService::class)->delete($student);
        } finally {
            $this->assertNotSoftDeleted($student);
            Storage::disk('local')->assertExists($path);
        }
    }
}
