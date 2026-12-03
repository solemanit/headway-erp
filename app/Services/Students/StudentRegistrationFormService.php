<?php

namespace App\Services\Students;

use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Documents\PdfService;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Response;
use Throwable;

/**
 * The printable "Student Registration Form" (GET /students/{student}/registration-pdf).
 *
 * dompdf is chrooted to the public directories, so the private photo is
 * embedded as a base64 data URI instead of a file path.
 */
class StudentRegistrationFormService
{
    public const string VIEW = 'pdf.students.registration-form';

    /** Image types dompdf can embed. */
    private const array EMBEDDABLE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public function __construct(
        private readonly PdfService $pdf,
        private readonly FilesystemFactory $filesystem,
    ) {}

    /** Inline PDF by default (preview/print), or an attachment when $download is true. */
    public function render(Student $student, bool $download = false): Response
    {
        return $this->pdf->render(
            self::VIEW,
            $this->viewData($student),
            'registration-form-'.$student->student_code,
            $download,
        );
    }

    /**
     * @return array{title: string, student: Student, photo: string|null, enrollments: Collection<int, Enrollment>}
     */
    public function viewData(Student $student): array
    {
        $enrollments = $student->enrollments()
            ->with([
                'course' => fn (Relation $course) => $course->withTrashed()->select(['id', 'code', 'name']),
                'batch' => fn (Relation $batch) => $batch->withTrashed()->select(['id', 'code', 'name']),
            ])
            ->orderBy('enrollment_date')
            ->orderBy('id')
            ->get();

        return [
            'title' => 'Student Registration Form',
            'student' => $student,
            'photo' => $this->photoDataUri($student),
            'enrollments' => $enrollments,
        ];
    }

    /** The student's photo as a data URI, or null when there is none or it cannot be embedded. */
    public function photoDataUri(Student $student): ?string
    {
        $path = $student->photo_path;
        if ($path === null || $path === '') {
            return null;
        }

        try {
            $disk = $this->filesystem->disk(StudentService::photoDisk());
            if (! $disk->exists($path)) {
                return null;
            }

            $contents = $disk->get($path);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (! is_string($contents) || $contents === '') {
            return null;
        }

        // The type is read from the image bytes, never from the file name.
        $image = @getimagesizefromstring($contents);
        $mimeType = is_array($image) ? (string) ($image['mime'] ?? '') : '';
        if (! in_array($mimeType, self::EMBEDDABLE_MIME_TYPES, true)) {
            return null;
        }

        return 'data:'.$mimeType.';base64,'.base64_encode($contents);
    }
}
