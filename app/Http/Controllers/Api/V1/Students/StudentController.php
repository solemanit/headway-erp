<?php

namespace App\Http\Controllers\Api\V1\Students;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Students\ChangeStudentStatusRequest;
use App\Http\Requests\Api\V1\Students\CheckStudentDuplicateRequest;
use App\Http\Requests\Api\V1\Students\IndexStudentsRequest;
use App\Http\Requests\Api\V1\Students\StoreStudentRequest;
use App\Http\Requests\Api\V1\Students\StudentOptionsRequest;
use App\Http\Requests\Api\V1\Students\UpdateStudentRequest;
use App\Http\Resources\V1\Students\StudentMatchResource;
use App\Http\Resources\V1\Students\StudentOptionResource;
use App\Http\Resources\V1\Students\StudentResource;
use App\Models\Student;
use App\Services\Students\StudentDuplicateFinder;
use App\Services\Students\StudentHistoryService;
use App\Services\Students\StudentMatch;
use App\Services\Students\StudentQueryService;
use App\Services\Students\StudentService;
use Illuminate\Http\JsonResponse;

class StudentController extends ApiController
{
    public function __construct(
        private readonly StudentService $students,
        private readonly StudentQueryService $queries,
        private readonly StudentHistoryService $history,
        private readonly StudentDuplicateFinder $duplicates,
    ) {}

    /** GET /students?search=&filter[...]=&sort=&per_page= */
    public function index(IndexStudentsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Student::class);

        $students = $this->queries->list($request)
            ->paginate($this->perPage())
            ->withQueryString();

        return $this->paginated(StudentResource::collection($students));
    }

    /** GET /students/options?search= — active students for the enrollment wizard. */
    public function options(StudentOptionsRequest $request): JsonResponse
    {
        $this->authorize('options', Student::class);

        return $this->success(
            $this->queries->options($request->search())->toBase()->map(fn (Student $student) => new StudentOptionResource($student)),
        );
    }

    /** GET /students/check-duplicate?phone=&email=&name=&exclude_id= */
    public function checkDuplicate(CheckStudentDuplicateRequest $request): JsonResponse
    {
        $this->authorize('checkDuplicates', Student::class);

        $matches = $this->duplicates->find($request->phone(), $request->email(), $request->name(), $request->excludeId());

        return $this->success([
            'has_matches' => $matches->isNotEmpty(),
            'requires_confirmation' => $matches->contains(fn (StudentMatch $match): bool => $match->isStrong()),
            'matches' => $matches->map(fn (StudentMatch $match): array => (new StudentMatchResource($match))->resolve($request))->all(),
        ]);
    }

    /** POST /students (multipart when a photo is attached) */
    public function store(StoreStudentRequest $request): JsonResponse
    {
        $this->authorize('create', Student::class);

        $student = $this->students->register($request->studentData(), $request->photo(), $request->confirmsDuplicate());

        return $this->created($this->profile($student), 'Student registered successfully.');
    }

    /** GET /students/{student} */
    public function show(Student $student): JsonResponse
    {
        $this->authorize('view', $student);

        return $this->success($this->profile($student));
    }

    /** PUT /students/{student} (multipart: POST with _method=PUT) */
    public function update(UpdateStudentRequest $request, Student $student): JsonResponse
    {
        $this->authorize('update', $student);

        $student = $this->students->update(
            $student,
            $request->studentData(),
            $request->photo(),
            $request->removesPhoto(),
            $request->confirmsDuplicate(),
        );

        return $this->success($this->profile($student), 'Student updated successfully.');
    }

    /** DELETE /students/{student} — only students without enrollments (soft delete). */
    public function destroy(Student $student): JsonResponse
    {
        $this->authorize('delete', $student);

        $this->students->delete($student);

        return $this->message('Student deleted.');
    }

    /** POST /students/{student}/status {status, reason?} */
    public function changeStatus(ChangeStudentStatusRequest $request, Student $student): JsonResponse
    {
        $this->authorize('changeStatus', $student);

        $student = $this->students->changeStatus($student, $request->status(), $request->reason());

        return $this->success($this->profile($student), 'Student status updated.');
    }

    /** Full profile: fields, financial/enrollment summary, creator/updater and UI abilities. */
    private function profile(Student $student): StudentResource
    {
        $student->load(['creator:id,name', 'updater:id,name']);

        return (new StudentResource($student))->withSummary($this->history->summary($student));
    }
}
