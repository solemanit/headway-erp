<?php

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Attendance\StoreStudentAttendanceRequest;
use App\Http\Requests\Api\V1\Attendance\StudentAttendanceMonthlyRequest;
use App\Http\Requests\Api\V1\Attendance\StudentAttendanceSheetRequest;
use App\Models\Batch;
use App\Models\StudentAttendance;
use App\Models\User;
use App\Services\Attendance\AttendanceCalendar;
use App\Services\Attendance\StudentAttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Student attendance per batch. Users without batches.edit only reach the
 * batches they teach (StudentAttendancePolicy).
 */
class StudentAttendanceController extends ApiController
{
    public function __construct(private readonly StudentAttendanceService $attendance) {}

    /** GET /attendance/students?batch_id=&date= → sheet of the batch on that date (attendance.view) */
    public function index(StudentAttendanceSheetRequest $request): JsonResponse
    {
        $batch = $request->batch();
        $date = $request->attendanceDate();
        $this->authorize('viewBatch', [StudentAttendance::class, $batch]);

        return $this->success($this->sheet($this->user($request), $batch, $date));
    }

    /** POST /attendance/students {batch_id, date, records: [{enrollment_id, status, remarks?}]} (attendance.create) */
    public function store(StoreStudentAttendanceRequest $request): JsonResponse
    {
        $batch = $request->batch();
        $date = $request->attendanceDate();
        $this->authorize('record', [StudentAttendance::class, $batch, $date]);

        $user = $this->user($request);
        $summary = $this->attendance->record($batch, $date, $request->records(), $user);

        return $this->success(
            $this->sheet($user, $batch->refresh(), $date),
            "Attendance saved ({$summary['created']} new, {$summary['updated']} updated, {$summary['unchanged']} unchanged).",
            200,
            $summary,
        );
    }

    /** GET /attendance/students/monthly?batch_id=&month=YYYY-MM (attendance.view) */
    public function monthly(StudentAttendanceMonthlyRequest $request): JsonResponse
    {
        $batch = $request->batch();
        $this->authorize('viewBatch', [StudentAttendance::class, $batch]);

        return $this->success($this->attendance->monthly($batch, $request->month()));
    }

    /** GET /attendance/students/monthly/export?batch_id=&month=&format=xlsx|pdf (attendance.export) */
    public function export(StudentAttendanceMonthlyRequest $request): Response
    {
        $batch = $request->batch();
        $this->authorize('export', [StudentAttendance::class, $batch]);

        return $this->attendance->export($batch, $request->month(), $request->exportFormat());
    }

    /**
     * The sheet plus what the current user may do with it.
     *
     * @return array<string, mixed>
     */
    private function sheet(User $user, Batch $batch, CarbonImmutable $date): array
    {
        $sheet = $this->attendance->sheet($batch, $date);

        $canRecord = $this->attendance->acceptsAttendance($batch)
            && ! $date->startOfDay()->gt(CarbonImmutable::today())
            && AttendanceCalendar::isWithinSchedule($date, $batch->start_date, $batch->end_date)
            && $user->can('record', [StudentAttendance::class, $batch, $date]);

        $sheet['can'] = [
            'record' => $canRecord,
            'edit' => $canRecord && $user->can('update', StudentAttendance::class),
            'manage' => $user->can('manage', StudentAttendance::class),
            'export' => $user->can('export', [StudentAttendance::class, $batch]),
        ];

        return $sheet;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
