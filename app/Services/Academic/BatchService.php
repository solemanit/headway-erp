<?php

namespace App\Services\Academic;

use App\Enums\BatchStatus;
use App\Enums\CourseStatus;
use App\Enums\EmploymentStatus;
use App\Enums\EnrollmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Batch;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\StudentAttendance;
use App\Services\Attendance\AttendanceSummary;
use App\Services\Audit\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Batches (batches.* permissions): scheduling, status lifecycle and the
 * assignment of enrollments to batches.
 *
 * - code: optional; generated as "{COURSE_CODE}-B{nn}" (B01, B02, …) when empty.
 * - The course must be active and the instructor an active employee flagged
 *   as instructor (checked when set or changed).
 * - Lifecycle: upcoming → running → completed; upcoming|running → cancelled
 *   (only without active enrollments). Every other transition is a 409.
 * - Seats: only active enrollments occupy a seat; capacity is enforced under a
 *   row lock on the batch.
 * - Enrollments are created by the Enrollment module; this service only sets
 *   their batch_id (and instructor_id when they have none).
 */
class BatchService
{
    /** Allowed class-day codes, in week order (Saturday first). */
    public const array CLASS_DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    /** @var array<string, list<string>> from status => allowed target statuses */
    public const array TRANSITIONS = [
        'upcoming' => ['running', 'cancelled'],
        'running' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<BatchStatus> */
    public static function allowedTransitions(BatchStatus $from): array
    {
        return array_map(fn (string $status) => BatchStatus::from($status), self::TRANSITIONS[$from->value]);
    }

    public static function canTransition(BatchStatus $from, BatchStatus $to): bool
    {
        return in_array($to->value, self::TRANSITIONS[$from->value], true);
    }

    /**
     * Filters: course_id, status, instructor_id, date_from / date_to (start date).
     * Sorts: start_date (default -start_date), code, name, end_date, status,
     * capacity, created_at, active_enrollments_count.
     *
     * @return LengthAwarePaginator<int, Batch>
     */
    public function paginate(string $search, int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(
            Batch::query()
                ->with(['course:id,code,name,status', 'instructor:id,employee_code,name'])
                ->withCount('activeEnrollments'),
        )
            ->allowedFilters(
                AllowedFilter::exact('course_id'),
                AllowedFilter::exact('status'),
                AllowedFilter::exact('instructor_id'),
                AllowedFilter::callback('date_from', fn (Builder $query, mixed $value) => $query->where('start_date', '>=', (string) $value)),
                AllowedFilter::callback('date_to', fn (Builder $query, mixed $value) => $query->where('start_date', '<=', (string) $value)),
            )
            ->allowedSorts('code', 'name', 'start_date', 'end_date', 'status', 'capacity', 'created_at', 'active_enrollments_count')
            ->defaultSort('-start_date', '-id')
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Batches for select boxes (max 50). By default open batches (upcoming or
     * running); for attendance, running and completed batches. When
     * $instructorId is given only batches taught by that employee are listed
     * (attendance scoping); pass 0 to list none.
     *
     * @return Collection<int, Batch>
     */
    public function options(string $search, ?int $courseId, bool $forAttendance = false, ?int $instructorId = null): Collection
    {
        $statuses = $forAttendance
            ? [BatchStatus::Running->value, BatchStatus::Completed->value]
            : [BatchStatus::Upcoming->value, BatchStatus::Running->value];

        return Batch::query()
            ->with('course:id,code,name')
            ->withCount('activeEnrollments')
            ->whereIn('status', $statuses)
            ->when($courseId !== null, fn (Builder $query) => $query->where('course_id', $courseId))
            ->when($instructorId !== null, fn (Builder $query) => $query->where('instructor_id', $instructorId))
            ->when($search !== '', fn (Builder $query) => $this->applySearch($query, $search))
            ->orderBy('code')
            ->limit(50)
            ->get();
    }

    /** @param  array<string, mixed>  $data  validated batch attributes (code optional) */
    public function create(array $data): Batch
    {
        $batch = DB::transaction(function () use ($data): Batch {
            // Serializes code generation per course.
            $course = Course::query()->whereKey($data['course_id'])->lockForUpdate()->firstOrFail();
            $this->ensureCourseIsActive($course);

            if (($data['instructor_id'] ?? null) !== null) {
                $this->ensureActiveInstructor((int) $data['instructor_id']);
            }

            $code = isset($data['code']) && $data['code'] !== '' ? $data['code'] : $this->generateCode($course);

            $batch = new Batch;
            $batch->fill([
                ...$data,
                'code' => $code,
                'capacity' => $data['capacity'] ?? 30,
                'status' => $data['status'] ?? BatchStatus::Upcoming->value,
            ]);
            $batch->save();

            return $batch;
        }, 3);

        return $this->loadDetails($batch);
    }

    /**
     * @param  array<string, mixed>  $data  validated subset of the batch attributes (never status)
     */
    public function update(Batch $batch, array $data): Batch
    {
        DB::transaction(function () use ($batch, $data): void {
            $locked = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            if (array_key_exists('course_id', $data) && (int) $data['course_id'] !== (int) $locked->course_id) {
                if ($locked->enrollments()->exists() || $locked->attendances()->exists()) {
                    throw new BusinessRuleException(
                        'The course of a batch with enrollments or attendance cannot be changed.',
                        409,
                        ['course_id' => ['The batch already has enrollments or attendance.']],
                        'batch_in_use',
                    );
                }

                $this->ensureCourseIsActive(Course::query()->whereKey($data['course_id'])->firstOrFail());
            }

            $previousInstructor = $locked->instructor_id;
            $instructorChanged = array_key_exists('instructor_id', $data) && $data['instructor_id'] !== null
                && (int) $data['instructor_id'] !== (int) $previousInstructor;
            if ($instructorChanged) {
                $this->ensureActiveInstructor((int) $data['instructor_id']);
            }

            if (array_key_exists('capacity', $data)) {
                $occupied = $locked->activeEnrollments()->count();
                if ((int) $data['capacity'] < $occupied) {
                    throw new BusinessRuleException(
                        "The capacity cannot be lower than the {$occupied} active enrollment(s) in this batch.",
                        422,
                        ['capacity' => ["The capacity must be at least {$occupied}."]],
                        'capacity_below_enrollments',
                    );
                }
            }

            $batch->fill($data)->save();

            if ($instructorChanged) {
                $this->reassignEnrollmentInstructors($batch, $previousInstructor);
            }
        }, 3);

        return $this->loadDetails($batch);
    }

    /** POST /batches/{batch}/status — see TRANSITIONS. */
    public function changeStatus(Batch $batch, BatchStatus $status): Batch
    {
        DB::transaction(function () use ($batch, $status): void {
            $locked = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! self::canTransition($from, $status)) {
                $allowed = array_map(fn (BatchStatus $target) => $target->label(), self::allowedTransitions($from));

                throw new BusinessRuleException(
                    "A {$from->label()} batch cannot be marked as {$status->label()}."
                        .($allowed === [] ? ' Its status can no longer change.' : ' Allowed: '.implode(', ', $allowed).'.'),
                    409,
                    [],
                    'invalid_status_transition',
                );
            }

            if ($status === BatchStatus::Cancelled) {
                $active = $locked->activeEnrollments()->count();
                if ($active > 0) {
                    throw new BusinessRuleException(
                        "This batch cannot be cancelled while {$active} active enrollment(s) are assigned to it. Move or unassign them first.",
                        409,
                        [],
                        'batch_has_active_enrollments',
                    );
                }
            }

            $locked->status = $status;
            $locked->save();

            $this->audit->log('batch.status_changed', $locked, ['status' => $from->value], ['status' => $status->value]);
        }, 3);

        return $this->loadDetails($batch->refresh());
    }

    /** Soft-deletes the batch; refused (409) when it has enrollments or attendance. */
    public function delete(Batch $batch): void
    {
        DB::transaction(function () use ($batch): void {
            $locked = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            $enrollments = $locked->enrollments()->count();
            $attendance = $locked->attendances()->count();
            if ($enrollments > 0 || $attendance > 0) {
                throw new BusinessRuleException(
                    'This batch cannot be deleted because it has '
                        .($enrollments > 0 ? "{$enrollments} enrollment(s)" : '')
                        .($enrollments > 0 && $attendance > 0 ? ' and ' : '')
                        .($attendance > 0 ? "{$attendance} attendance record(s)" : '')
                        .'. Cancel it instead.',
                    409,
                    [],
                    'batch_in_use',
                );
            }

            $locked->delete();
        }, 3);
    }

    /**
     * Active enrollments of the batch with their student and attendance totals
     * in this batch, ordered by student name.
     *
     * @return list<array<string, mixed>>
     */
    public function students(Batch $batch): array
    {
        $enrollments = $batch->activeEnrollments()
            ->with('student:id,student_code,name,phone,email')
            ->get(['id', 'enrollment_no', 'student_id', 'course_id', 'batch_id', 'instructor_id', 'enrollment_date', 'status']);

        $totals = $this->attendanceTotals($batch, $enrollments->modelKeys());

        return $enrollments
            ->sortBy(fn (Enrollment $enrollment) => mb_strtolower((string) $enrollment->student?->name).'|'.$enrollment->enrollment_no)
            ->values()
            ->map(fn (Enrollment $enrollment): array => [
                'enrollment_id' => $enrollment->id,
                'enrollment_no' => $enrollment->enrollment_no,
                'enrollment_date' => $enrollment->enrollment_date->toDateString(),
                'status' => $enrollment->status->value,
                'status_label' => $enrollment->status->label(),
                'instructor_id' => $enrollment->instructor_id,
                'student' => $enrollment->student === null ? null : [
                    'id' => $enrollment->student->id,
                    'student_code' => $enrollment->student->student_code,
                    'name' => $enrollment->student->name,
                    'phone' => $enrollment->student->phone,
                    'email' => $enrollment->student->email,
                ],
                'attendance' => $totals[$enrollment->id] ?? AttendanceSummary::withStudentPercentage([]),
            ])
            ->all();
    }

    /**
     * Assigns active enrollments of the batch's course to the batch. Already
     * assigned enrollments are skipped; enrollments in another batch are moved.
     * Capacity is checked under a lock on the batch row.
     *
     * Enrollments without an instructor, or whose instructor is the one of the
     * batch they leave, take this batch's instructor (as when a batch's
     * instructor changes); a personally assigned instructor is kept.
     *
     * @param  list<int>  $enrollmentIds
     * @return array{assigned: int, already_assigned: int}
     */
    public function assignStudents(Batch $batch, array $enrollmentIds): array
    {
        return DB::transaction(function () use ($batch, $enrollmentIds): array {
            $locked = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw new BusinessRuleException(
                    "Students cannot be assigned to a {$locked->status->label()} batch.",
                    409,
                    [],
                    'batch_closed',
                );
            }

            $enrollmentIds = array_values(array_unique(array_map('intval', $enrollmentIds)));
            $enrollments = Enrollment::query()->whereKey($enrollmentIds)->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            foreach ($enrollmentIds as $index => $id) {
                $enrollment = $enrollments->get($id);
                if ($enrollment === null) {
                    $errors["enrollment_ids.{$index}"] = ['The selected enrollment does not exist.'];
                } elseif ($enrollment->status !== EnrollmentStatus::Active) {
                    $errors["enrollment_ids.{$index}"] = ["Enrollment {$enrollment->enrollment_no} is {$enrollment->status->label()}; only active enrollments can be assigned."];
                } elseif ((int) $enrollment->course_id !== (int) $locked->course_id) {
                    $errors["enrollment_ids.{$index}"] = ["Enrollment {$enrollment->enrollment_no} is for a different course."];
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some enrollments cannot be assigned to this batch.', 422, $errors, 'invalid_enrollments');
            }

            $toAssign = $enrollments->filter(fn (Enrollment $enrollment) => (int) $enrollment->batch_id !== (int) $locked->getKey());

            $available = $locked->capacity - $locked->activeEnrollments()->count();
            if ($toAssign->count() > $available) {
                throw new BusinessRuleException(
                    'This batch has only '.max(0, $available).' seat(s) left; '.$toAssign->count().' enrollment(s) were selected.',
                    422,
                    ['enrollment_ids' => ['Not enough seats in this batch.']],
                    'batch_full',
                );
            }

            $previousInstructors = Batch::withTrashed()
                ->whereKey($toAssign->pluck('batch_id')->filter()->unique()->values()->all())
                ->pluck('instructor_id', 'id');

            $movedFrom = [];
            foreach ($toAssign as $enrollment) {
                $previousInstructorId = null;
                if ($enrollment->batch_id !== null) {
                    $movedFrom[(string) $enrollment->getKey()] = (int) $enrollment->batch_id;
                    $previousInstructorId = $previousInstructors->get($enrollment->batch_id);
                }

                $followsBatch = $enrollment->instructor_id === null
                    || ($previousInstructorId !== null && (int) $enrollment->instructor_id === (int) $previousInstructorId);
                if ($followsBatch) {
                    $enrollment->instructor_id = $locked->instructor_id;
                }

                $enrollment->batch_id = $locked->getKey();
                $enrollment->save();
            }

            if ($toAssign->isNotEmpty()) {
                $this->audit->log('batch.students_assigned', $locked, [], [
                    'enrollment_ids' => $toAssign->keys()->map(fn (mixed $id): int => (int) $id)->sort()->values()->all(),
                ], ['moved_from_batches' => $movedFrom]);
            }

            return [
                'assigned' => $toAssign->count(),
                'already_assigned' => $enrollments->count() - $toAssign->count(),
            ];
        }, 3);
    }

    /**
     * Removes an enrollment from the batch (batch_id = null). Its attendance
     * history is kept. Not allowed once the batch is completed.
     */
    public function unassignStudent(Batch $batch, Enrollment $enrollment): void
    {
        DB::transaction(function () use ($batch, $enrollment): void {
            $locked = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();
            $enrollment = Enrollment::query()->whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $enrollment->batch_id !== (int) $locked->getKey()) {
                throw new BusinessRuleException('This enrollment is not assigned to this batch.', 404, [], 'not_in_batch');
            }

            if ($locked->status === BatchStatus::Completed) {
                throw new BusinessRuleException('Students cannot be removed from a completed batch.', 409, [], 'batch_completed');
            }

            $enrollment->batch_id = null;
            $enrollment->save();

            $this->audit->log('batch.student_unassigned', $locked, ['enrollment_id' => $enrollment->getKey()], [], [
                'enrollment_no' => $enrollment->enrollment_no,
            ]);
        }, 3);
    }

    /**
     * Attendance totals per enrollment in this batch.
     *
     * @param  list<int>  $enrollmentIds
     * @return array<int, array{present: int, absent: int, late: int, excused: int, marked: int, percentage: float|null}>
     */
    public function attendanceTotals(Batch $batch, array $enrollmentIds, ?string $from = null, ?string $to = null): array
    {
        if ($enrollmentIds === []) {
            return [];
        }

        $rows = StudentAttendance::query()
            ->where('batch_id', $batch->getKey())
            ->whereIn('enrollment_id', $enrollmentIds)
            ->when($from !== null, fn (Builder $query) => $query->where('attendance_date', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('attendance_date', '<=', $to))
            ->groupBy('enrollment_id', 'status')
            ->select('enrollment_id', 'status')
            ->selectRaw('COUNT(*) AS aggregate')
            ->toBase()
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->enrollment_id][(string) $row->status] = (int) $row->aggregate;
        }

        $totals = [];
        foreach ($counts as $enrollmentId => $statusCounts) {
            $totals[$enrollmentId] = AttendanceSummary::withStudentPercentage($statusCounts);
        }

        return $totals;
    }

    public function loadDetails(Batch $batch): Batch
    {
        return $batch
            ->load(['course:id,code,name,status', 'instructor:id,employee_code,name'])
            ->loadCount('activeEnrollments');
    }

    /** Next free "{COURSE_CODE}-B{nn}" code (deleted batches included). */
    private function generateCode(Course $course): string
    {
        $prefix = $course->code.'-B';

        // LIKE wildcards inside the course code only widen the match; the prefix is re-checked below.
        $highest = 0;
        foreach (Batch::withTrashed()->where('code', 'like', $prefix.'%')->pluck('code') as $code) {
            $suffix = substr((string) $code, strlen($prefix));
            if (str_starts_with((string) $code, $prefix) && $suffix !== '' && ctype_digit($suffix)) {
                $highest = max($highest, (int) $suffix);
            }
        }

        do {
            $highest++;
            $code = $prefix.str_pad((string) $highest, 2, '0', STR_PAD_LEFT);
        } while (Batch::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    private function ensureCourseIsActive(Course $course): void
    {
        if ($course->status !== CourseStatus::Active) {
            throw new BusinessRuleException(
                "Batches can only be scheduled for active courses. {$course->code} is {$course->status->label()}.",
                422,
                ['course_id' => ['The selected course is not active.']],
                'course_not_active',
            );
        }
    }

    private function ensureActiveInstructor(int $employeeId): void
    {
        $employee = Employee::query()->whereKey($employeeId)->first(['id', 'employment_status', 'is_instructor']);

        if ($employee === null || $employee->employment_status !== EmploymentStatus::Active || ! $employee->is_instructor) {
            throw new BusinessRuleException(
                'The instructor must be an active employee marked as instructor.',
                422,
                ['instructor_id' => ['The selected employee is not an active instructor.']],
                'invalid_instructor',
            );
        }
    }

    /**
     * Enrollments of the batch that followed the previous batch instructor (or
     * had none) now follow the new one.
     */
    private function reassignEnrollmentInstructors(Batch $batch, ?int $previousInstructorId): void
    {
        $batch->activeEnrollments()
            ->where(fn (Builder $query) => $previousInstructorId === null
                ? $query->whereNull('instructor_id')
                : $query->whereNull('instructor_id')->orWhere('instructor_id', $previousInstructorId))
            ->get()
            ->each(function (Enrollment $enrollment) use ($batch): void {
                $enrollment->instructor_id = $batch->instructor_id;
                $enrollment->save();
            });
    }

    private function applySearch(Builder $query, string $search): void
    {
        $query->where(fn (Builder $inner) => $inner
            ->search($search)
            ->orWhereHas('course', fn (Builder $course) => $course->search($search)));
    }
}
