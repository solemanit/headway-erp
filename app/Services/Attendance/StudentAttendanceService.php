<?php

namespace App\Services\Attendance;

use App\Enums\BatchStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentAttendanceStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\PdfService;
use App\Support\ExportResponder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Student attendance per batch and day (unique per batch, student and date).
 *
 * Recording rules (authorization — attendance.create/edit/manage and the
 * instructor scoping — lives in StudentAttendancePolicy):
 * - the batch must be running or completed (409 otherwise);
 * - the date must not be in the future and must fall within the batch's
 *   start/end dates when they are set;
 * - every enrollment must be active and assigned to the batch;
 * - changing an existing mark requires attendance.edit.
 */
class StudentAttendanceService
{
    /** Single-letter codes used in registers and exports. */
    public const array STATUS_CODES = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'excused' => 'E'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PdfService $pdf,
    ) {}

    /**
     * The attendance sheet of a batch on a date: one row per active enrollment
     * in the batch with its current mark (or null) and remarks.
     *
     * @return array<string, mixed>
     */
    public function sheet(Batch $batch, CarbonImmutable $date): array
    {
        $batch->loadMissing(['course:id,code,name', 'instructor:id,employee_code,name']);

        $enrollments = $this->sortByStudent(
            $batch->activeEnrollments()->with('student:id,student_code,name,phone')->get(['id', 'enrollment_no', 'student_id', 'batch_id', 'status']),
        );

        $records = StudentAttendance::query()
            ->with('recorder:id,name')
            ->where('batch_id', $batch->getKey())
            ->where('attendance_date', $date->toDateString())
            ->get()
            ->keyBy('student_id');

        $rows = $enrollments->map(function (Enrollment $enrollment) use ($records): array {
            /** @var StudentAttendance|null $record */
            $record = $records->get($enrollment->student_id);

            return [
                'enrollment_id' => $enrollment->id,
                'enrollment_no' => $enrollment->enrollment_no,
                'student' => $this->student($enrollment),
                'status' => $record?->status->value,
                'status_label' => $record?->status->label(),
                'remarks' => $record?->remarks,
                'recorded_by' => $record?->recorder === null ? null : ['id' => $record->recorder->id, 'name' => $record->recorder->name],
                'recorded_at' => $record?->updated_at?->toIso8601String(),
            ];
        })->values()->all();

        $marked = array_values(array_filter(array_column($rows, 'status')));

        return [
            'batch' => $this->batchSummary($batch),
            'date' => $date->toDateString(),
            'weekday' => AttendanceCalendar::weekday($date),
            'is_class_day' => AttendanceCalendar::isClassDay($date, $batch->class_days, $batch->start_date, $batch->end_date),
            'is_within_schedule' => AttendanceCalendar::isWithinSchedule($date, $batch->start_date, $batch->end_date),
            'is_future' => $date->startOfDay()->gt(CarbonImmutable::today()),
            'is_locked' => AttendanceLock::isLocked($date),
            'batch_accepts_attendance' => $this->acceptsAttendance($batch),
            'rows' => $rows,
            'counts' => [
                'total' => count($rows),
                'unmarked' => count($rows) - count($marked),
                ...AttendanceSummary::studentTotals($marked),
            ],
        ];
    }

    /**
     * Bulk upsert of one day's attendance for a batch, in one transaction.
     *
     * @param  list<array{enrollment_id: int, status: string, remarks?: string|null}>  $records
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function record(Batch $batch, CarbonImmutable $date, array $records, User $user): array
    {
        return DB::transaction(function () use ($batch, $date, $records, $user): array {
            $batch = Batch::query()->whereKey($batch->getKey())->lockForUpdate()->firstOrFail();

            if (! $this->acceptsAttendance($batch)) {
                throw new BusinessRuleException(
                    "Attendance can only be recorded for running or completed batches; this batch is {$batch->status->label()}.",
                    409,
                    [],
                    'batch_not_in_session',
                );
            }

            $this->ensureDateAllowed($batch, $date);

            $enrollments = Enrollment::query()
                ->whereKey(array_column($records, 'enrollment_id'))
                ->get(['id', 'enrollment_no', 'student_id', 'batch_id', 'status'])
                ->keyBy('id');

            $errors = [];
            foreach ($records as $index => $record) {
                $enrollment = $enrollments->get((int) $record['enrollment_id']);
                if ($enrollment === null || (int) $enrollment->batch_id !== (int) $batch->getKey()) {
                    $errors["records.{$index}.enrollment_id"] = ['This enrollment is not assigned to the batch.'];
                } elseif ($enrollment->status !== EnrollmentStatus::Active) {
                    $errors["records.{$index}.enrollment_id"] = ["Enrollment {$enrollment->enrollment_no} is {$enrollment->status->label()}; attendance can only be recorded for active enrollments."];
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some attendance records are invalid.', 422, $errors, 'invalid_attendance_records');
            }

            if ($enrollments->pluck('student_id')->duplicates()->isNotEmpty()) {
                throw new BusinessRuleException(
                    'A student can only be marked once per day in a batch.',
                    422,
                    ['records' => ['The records contain the same student more than once.']],
                    'duplicate_student',
                );
            }

            $existing = StudentAttendance::query()
                ->where('batch_id', $batch->getKey())
                ->where('attendance_date', $date->toDateString())
                ->whereIn('student_id', $enrollments->pluck('student_id')->all())
                ->lockForUpdate()
                ->get()
                ->keyBy('student_id');

            $creates = [];
            $updates = [];
            $unchanged = 0;
            foreach ($records as $record) {
                /** @var Enrollment $enrollment */
                $enrollment = $enrollments->get((int) $record['enrollment_id']);
                $status = StudentAttendanceStatus::from($record['status']);
                /** @var StudentAttendance|null $current */
                $current = $existing->get($enrollment->student_id);

                $attributes = ['enrollment_id' => $enrollment->id, 'status' => $status];
                if (array_key_exists('remarks', $record)) {
                    $attributes['remarks'] = self::remarks($record['remarks']);
                }

                if ($current === null) {
                    $creates[] = [
                        'batch_id' => $batch->getKey(),
                        'student_id' => $enrollment->student_id,
                        'attendance_date' => $date->toDateString(),
                        'remarks' => null,
                        ...$attributes,
                    ];

                    continue;
                }

                $changed = $current->status !== $status
                    || (int) $current->enrollment_id !== (int) $enrollment->id
                    || (array_key_exists('remarks', $attributes) && $current->remarks !== $attributes['remarks']);

                if ($changed) {
                    $updates[] = [$current, $attributes];
                } else {
                    $unchanged++;
                }
            }

            if ($updates !== []) {
                Gate::forUser($user)->authorize('update', StudentAttendance::class);
            }

            foreach ($creates as $attributes) {
                StudentAttendance::create([...$attributes, 'recorded_by' => $user->getKey()]);
            }
            foreach ($updates as [$current, $attributes]) {
                $current->fill([...$attributes, 'recorded_by' => $user->getKey()])->save();
            }

            $summary = ['created' => count($creates), 'updated' => count($updates), 'unchanged' => $unchanged];

            if ($summary['created'] + $summary['updated'] > 0) {
                $this->audit->log('attendance.students_recorded', $batch, [], [], [
                    'date' => $date->toDateString(),
                    ...$summary,
                ]);
            }

            return $summary;
        }, 3);
    }

    /**
     * Monthly register of a batch: every day of the month (class days flagged),
     * per-student daily statuses and totals, and overall totals. Students are
     * the batch's active enrollments plus any enrollment with attendance in the
     * batch that month.
     *
     * @return array<string, mixed>
     */
    public function monthly(Batch $batch, CarbonImmutable $month): array
    {
        $batch->loadMissing(['course:id,code,name', 'instructor:id,employee_code,name']);
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();

        $records = StudentAttendance::query()
            ->where('batch_id', $batch->getKey())
            ->whereBetween('attendance_date', [$from, $to])
            ->get(['id', 'enrollment_id', 'student_id', 'attendance_date', 'status']);

        $enrollmentIds = $records->pluck('enrollment_id')
            ->merge($batch->activeEnrollments()->pluck('id'))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $enrollments = $this->sortByStudent(
            Enrollment::query()
                ->with('student:id,student_code,name,phone')
                ->whereKey($enrollmentIds)
                ->get(['id', 'enrollment_no', 'student_id', 'batch_id', 'status']),
        );

        $byEnrollment = $records->groupBy('enrollment_id');

        $students = $enrollments->map(function (Enrollment $enrollment) use ($byEnrollment, $batch): array {
            /** @var Collection<int, StudentAttendance> $own */
            $own = $byEnrollment->get($enrollment->id, new Collection);

            $statuses = [];
            foreach ($own->sortBy(fn (StudentAttendance $record) => $record->attendance_date->toDateString()) as $record) {
                $statuses[$record->attendance_date->toDateString()] = $record->status->value;
            }

            return [
                'enrollment_id' => $enrollment->id,
                'enrollment_no' => $enrollment->enrollment_no,
                'enrollment_status' => $enrollment->status->value,
                'enrollment_status_label' => $enrollment->status->label(),
                'in_batch' => (int) $enrollment->batch_id === (int) $batch->getKey() && $enrollment->status === EnrollmentStatus::Active,
                'student' => $this->student($enrollment),
                'statuses' => (object) $statuses,
                'totals' => AttendanceSummary::studentTotals($statuses),
            ];
        })->values()->all();

        $days = AttendanceCalendar::monthDays($month, $batch->class_days, $batch->start_date, $batch->end_date);

        return [
            'batch' => $this->batchSummary($batch),
            'month' => $month->format('Y-m'),
            'month_label' => $month->format('F Y'),
            'days' => $days,
            'class_days_count' => count(array_filter($days, fn (array $day) => $day['is_class_day'] === true)),
            'marked_days_count' => $records->map(fn (StudentAttendance $record) => $record->attendance_date->toDateString())->unique()->count(),
            'students' => $students,
            'totals' => AttendanceSummary::studentTotals($records->map(fn (StudentAttendance $record) => $record->status)),
        ];
    }

    /** XLSX or PDF download of the monthly register. */
    public function export(Batch $batch, CarbonImmutable $month, string $format): Response
    {
        $register = $this->monthly($batch, $month);
        $title = 'Student Attendance '.$batch->code.' '.$register['month_label'];

        if ($format === 'pdf') {
            return $this->pdf->render(
                'pdf.attendance.student-monthly',
                ['title' => 'Student Attendance Register', 'register' => $register, 'statusCodes' => self::STATUS_CODES],
                'student-attendance-'.$batch->code.'-'.$register['month'],
                true,
                PdfService::LANDSCAPE,
            );
        }

        $columns = [
            ['key' => 'student_code', 'label' => 'Student ID'],
            ['key' => 'student_name', 'label' => 'Student'],
            ['key' => 'enrollment_no', 'label' => 'Enrollment No'],
        ];
        foreach ($register['days'] as $day) {
            $columns[] = ['key' => 'day_'.$day['day'], 'label' => sprintf('%02d %s', $day['day'], ucfirst($day['weekday'])), 'align' => 'center'];
        }
        array_push(
            $columns,
            ['key' => 'present', 'label' => 'Present', 'format' => 'number'],
            ['key' => 'absent', 'label' => 'Absent', 'format' => 'number'],
            ['key' => 'late', 'label' => 'Late', 'format' => 'number'],
            ['key' => 'excused', 'label' => 'Excused', 'format' => 'number'],
            ['key' => 'marked', 'label' => 'Marked Days', 'format' => 'number'],
            ['key' => 'percentage', 'label' => 'Attendance %', 'format' => 'number'],
        );

        $rows = array_map(function (array $student) use ($register): array {
            $statuses = (array) $student['statuses'];
            $row = [
                'student_code' => $student['student']['student_code'] ?? null,
                'student_name' => $student['student']['name'] ?? null,
                'enrollment_no' => $student['enrollment_no'],
            ];
            foreach ($register['days'] as $day) {
                $status = $statuses[$day['date']] ?? null;
                $row['day_'.$day['day']] = $status === null ? null : self::STATUS_CODES[$status];
            }

            return [...$row, ...$student['totals']];
        }, $register['students']);

        return ExportResponder::download('xlsx', $title, $columns, $rows);
    }

    public function acceptsAttendance(Batch $batch): bool
    {
        return in_array($batch->status, [BatchStatus::Running, BatchStatus::Completed], true);
    }

    /** @return array<string, mixed> */
    public function batchSummary(Batch $batch): array
    {
        return [
            'id' => $batch->id,
            'code' => $batch->code,
            'name' => $batch->name,
            'status' => $batch->status->value,
            'status_label' => $batch->status->label(),
            'course' => $batch->course === null ? null : [
                'id' => $batch->course->id,
                'code' => $batch->course->code,
                'name' => $batch->course->name,
            ],
            'instructor' => $batch->instructor === null ? null : [
                'id' => $batch->instructor->id,
                'employee_code' => $batch->instructor->employee_code,
                'name' => $batch->instructor->name,
            ],
            'start_date' => $batch->start_date?->toDateString(),
            'end_date' => $batch->end_date?->toDateString(),
            'class_days' => $batch->class_days ?? [],
            'start_time' => $batch->start_time === null ? null : substr($batch->start_time, 0, 5),
            'end_time' => $batch->end_time === null ? null : substr($batch->end_time, 0, 5),
            'room' => $batch->room,
        ];
    }

    private function ensureDateAllowed(Batch $batch, CarbonImmutable $date): void
    {
        if ($date->startOfDay()->gt(CarbonImmutable::today())) {
            throw new BusinessRuleException('Attendance cannot be recorded for a future date.', 422, ['date' => ['The date cannot be in the future.']], 'future_date');
        }

        if (! AttendanceCalendar::isWithinSchedule($date, $batch->start_date, $batch->end_date)) {
            $range = ($batch->start_date?->toDateString() ?? '…').' – '.($batch->end_date?->toDateString() ?? '…');

            throw new BusinessRuleException(
                "The date is outside the batch schedule ({$range}).",
                422,
                ['date' => ["The date must be within the batch schedule ({$range})."]],
                'outside_batch_schedule',
            );
        }
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return Collection<int, Enrollment>
     */
    private function sortByStudent(Collection $enrollments): Collection
    {
        return $enrollments
            ->sortBy(fn (Enrollment $enrollment) => mb_strtolower((string) $enrollment->student?->name).'|'.$enrollment->enrollment_no)
            ->values();
    }

    /** @return array{id: int, student_code: string, name: string, phone: string|null}|null */
    private function student(Enrollment $enrollment): ?array
    {
        $student = $enrollment->student;

        return $student === null ? null : [
            'id' => $student->id,
            'student_code' => $student->student_code,
            'name' => $student->name,
            'phone' => $student->phone,
        ];
    }

    private static function remarks(mixed $remarks): ?string
    {
        $remarks = is_string($remarks) ? trim($remarks) : null;

        return $remarks === null || $remarks === '' ? null : $remarks;
    }
}
