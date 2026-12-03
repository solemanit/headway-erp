<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Students\UploadStudentPhotoRequest;
use App\Http\Resources\V1\Students\StudentResource;
use App\Models\Student;
use App\Services\Students\StudentHistoryService;
use App\Services\Students\StudentService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The student's private photo: served inline to students.view, replaced with students.edit. */
class StudentPhotoController extends ApiController
{
    public function __construct(
        private readonly StudentService $students,
        private readonly StudentHistoryService $history,
    ) {}

    /** GET /students/{student}/photo */
    public function show(Student $student): StreamedResponse
    {
        $this->authorize('view', $student);

        return $this->students->photo($student);
    }

    /** POST /students/{student}/photo (multipart: photo) */
    public function store(UploadStudentPhotoRequest $request, Student $student): JsonResponse
    {
        $this->authorize('update', $student);

        $student = $this->students->updatePhoto($student, $request->photo());
        $student->load(['creator:id,name', 'updater:id,name']);

        return $this->success(
            (new StudentResource($student))->withSummary($this->history->summary($student)),
            'Photo uploaded successfully.',
        );
    }
}
