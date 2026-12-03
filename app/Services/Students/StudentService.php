<?php

namespace App\Services\Students;

use App\Enums\StudentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Student;
use App\Services\Audit\AuditLogger;
use App\Services\Files\FileStorageService;
use App\Services\Numbering\DocumentNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Student registration and profile management (students.* permissions;
 * authorization is enforced by StudentPolicy before these methods run).
 *
 * Photos are private files on the local disk, served only through the
 * authorized GET /students/{student}/photo endpoint. A new photo is stored
 * before the database transaction (and removed again if it fails); a replaced
 * or removed photo is deleted only after the transaction has committed.
 */
class StudentService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly FileStorageService $files,
        private readonly StudentDuplicateFinder $duplicates,
        private readonly AuditLogger $audit,
    ) {}

    public static function photoDisk(): string
    {
        return (string) config('erp.uploads.private_disk', 'local');
    }

    public static function photoDirectory(): string
    {
        return (string) config('erp.uploads.directories.student_photos', 'student-photos');
    }

    /**
     * Registers a student. The student code (e.g. HIT-2026-00001) is issued for
     * the registration year inside the transaction.
     *
     * @param  array<string, mixed>  $data  validated profile fields (StoreStudentRequest::studentData())
     *
     * @throws PossibleDuplicateStudentException when a student with the same name and phone exists and $confirmDuplicate is false
     */
    public function register(array $data, ?UploadedFile $photo = null, bool $confirmDuplicate = false): Student
    {
        $matches = $this->duplicates->strongMatches((string) $data['name'], (string) $data['phone']);
        if ($matches->isNotEmpty() && ! $confirmDuplicate) {
            throw new PossibleDuplicateStudentException($matches);
        }

        $data['registration_date'] = $data['registration_date'] ?? today()->toDateString();
        $data['status'] = $data['status'] ?? StudentStatus::Active->value;

        $photoPath = $photo !== null ? $this->storePhoto($photo) : null;

        try {
            return DB::transaction(function () use ($data, $photoPath, $matches): Student {
                $student = Student::query()->create([
                    ...$data,
                    'student_code' => $this->numbers->next('student', CarbonImmutable::parse($data['registration_date'])),
                    'photo_path' => $photoPath,
                ]);

                $this->logConfirmedDuplicate($student, $matches);

                return $student;
            }, 3);
        } catch (Throwable $e) {
            $this->files->delete($photoPath, self::photoDisk());

            throw $e;
        }
    }

    /**
     * Updates the profile. Status is changed only through changeStatus(). When
     * the name or phone changes to those of another student, the same duplicate
     * confirmation as for a registration is required.
     *
     * @param  array<string, mixed>  $data  validated profile fields (UpdateStudentRequest::studentData())
     *
     * @throws PossibleDuplicateStudentException
     */
    public function update(
        Student $student,
        array $data,
        ?UploadedFile $photo = null,
        bool $removePhoto = false,
        bool $confirmDuplicate = false,
    ): Student {
        $matches = $this->identityChanged($student, $data)
            ? $this->duplicates->strongMatches((string) $data['name'], (string) $data['phone'], $student->getKey())
            : collect();

        if ($matches->isNotEmpty() && ! $confirmDuplicate) {
            throw new PossibleDuplicateStudentException($matches);
        }

        $oldPhotoPath = $student->photo_path;
        $newPhotoPath = $photo !== null ? $this->storePhoto($photo) : null;

        try {
            // Single attempt: the route-bound model is mutated in place, which a retry could not replay.
            DB::transaction(function () use ($student, $data, $oldPhotoPath, $newPhotoPath, $removePhoto, $matches): void {
                $student->fill($data);
                if ($newPhotoPath !== null) {
                    $student->photo_path = $newPhotoPath;
                } elseif ($removePhoto) {
                    $student->photo_path = null;
                }
                $student->save();

                $this->logConfirmedDuplicate($student, $matches);
                $this->afterPhotoChange($student, $oldPhotoPath);
            });
        } catch (Throwable $e) {
            $this->files->delete($newPhotoPath, self::photoDisk());

            throw $e;
        }

        return $student;
    }

    /** Stores a new photo and points the student at it (the old file is deleted after commit). */
    public function updatePhoto(Student $student, UploadedFile $photo): Student
    {
        $oldPhotoPath = $student->photo_path;
        $newPhotoPath = $this->storePhoto($photo);

        try {
            DB::transaction(function () use ($student, $oldPhotoPath, $newPhotoPath): void {
                $student->photo_path = $newPhotoPath;
                $student->save();

                $this->afterPhotoChange($student, $oldPhotoPath);
            });
        } catch (Throwable $e) {
            $this->files->delete($newPhotoPath, self::photoDisk());

            throw $e;
        }

        return $student;
    }

    /** Streams the student's photo for inline display (404 when there is none). */
    public function photo(Student $student): StreamedResponse
    {
        if (blank($student->photo_path)) {
            throw new NotFoundHttpException('This student has no photo.');
        }

        $extension = pathinfo((string) $student->photo_path, PATHINFO_EXTENSION);

        return $this->files->inline(
            (string) $student->photo_path,
            $student->student_code.($extension !== '' ? '.'.$extension : ''),
            self::photoDisk(),
        );
    }

    /**
     * Changes the status (reason required for suspended/inactive, enforced by the
     * request) and records a student.status_changed audit entry.
     */
    public function changeStatus(Student $student, StudentStatus $status, ?string $reason): Student
    {
        $reason = filled($reason) ? trim((string) $reason) : null;

        return DB::transaction(function () use ($student, $status, $reason): Student {
            /** @var Student $locked */
            $locked = Student::query()->whereKey($student->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === $status) {
                throw new BusinessRuleException(
                    "The student is already {$status->label()}.",
                    409,
                    [],
                    'status_unchanged',
                );
            }

            $old = $locked->status;
            $locked->forceFill([
                'status' => $status,
                'updated_by' => Auth::id() ?? $locked->updated_by,
            ])->saveQuietly();

            $this->audit->log(
                'student.status_changed',
                $locked,
                ['status' => $old->value],
                ['status' => $status->value],
                ['reason' => $reason],
            );

            return $locked;
        }, 3);
    }

    /**
     * Soft-deletes a student without enrollment history (409 otherwise — such
     * students should be marked inactive). The photo is removed after commit.
     */
    public function delete(Student $student): void
    {
        DB::transaction(function () use ($student): void {
            /** @var Student $locked */
            $locked = Student::query()->whereKey($student->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->enrollments()->exists()) {
                throw new BusinessRuleException(
                    'This student has enrollment records and cannot be deleted. Mark the student as inactive instead.',
                    409,
                    [],
                    'student_has_enrollments',
                );
            }

            $photoPath = $locked->photo_path;
            $locked->delete();

            if (filled($photoPath)) {
                // The soft_deleted audit entry keeps the old path; the row no longer points at a removed file.
                $locked->forceFill(['photo_path' => null])->saveQuietly();
                DB::afterCommit(fn () => $this->files->delete($photoPath, self::photoDisk()));
            }
        }, 3);
    }

    private function storePhoto(UploadedFile $photo): string
    {
        return $this->files->store($photo, self::photoDirectory(), self::photoDisk())['path'];
    }

    /** Audits a photo change and schedules removal of the previous file once committed. */
    private function afterPhotoChange(Student $student, ?string $oldPhotoPath): void
    {
        $newPhotoPath = $student->photo_path;
        if ($newPhotoPath === $oldPhotoPath) {
            return;
        }

        if ($newPhotoPath !== null) {
            $this->audit->log('student.photo_updated', $student, [], [], ['replaced' => $oldPhotoPath !== null]);
        } else {
            $this->audit->log('student.photo_removed', $student);
        }

        if ($oldPhotoPath !== null) {
            DB::afterCommit(fn () => $this->files->delete($oldPhotoPath, self::photoDisk()));
        }
    }

    /**
     * @param  Collection<int, StudentMatch>  $matches
     */
    private function logConfirmedDuplicate(Student $student, Collection $matches): void
    {
        if ($matches->isEmpty()) {
            return;
        }

        $this->audit->log('student.duplicate_confirmed', $student, [], [], [
            'matches' => $matches
                ->map(fn (StudentMatch $match): array => [
                    'id' => $match->student->getKey(),
                    'student_code' => $match->student->student_code,
                ])
                ->values()
                ->all(),
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function identityChanged(Student $student, array $data): bool
    {
        return StudentDuplicateFinder::normalizeName((string) $data['name']) !== StudentDuplicateFinder::normalizeName($student->name)
            || StudentDuplicateFinder::phoneDigits((string) $data['phone']) !== StudentDuplicateFinder::phoneDigits($student->phone);
    }
}
