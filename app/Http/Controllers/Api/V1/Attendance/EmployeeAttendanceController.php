<?php

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Attendance\EmployeeAttendanceMonthlyRequest;
use App\Http\Requests\Api\V1\Attendance\EmployeeAttendanceSheetRequest;
use App\Http\Requests\Api\V1\Attendance\StoreEmployeeAttendanceRequest;
use App\Models\EmployeeAttendance;
use App\Models\User;
use App\Services\Attendance\EmployeeAttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff attendance. Users holding attendance.view without employees.view see
 * only their own attendance (EmployeeAttendancePolicy::viewAll).
 */
class EmployeeAttendanceController extends ApiController
{
    public function __construct(private readonly EmployeeAttendanceService $attendance) {}

    /** GET /attendance/employees?date=&department_id=&instructors_only= (attendance.view) */
    public function index(EmployeeAttendanceSheetRequest $request): JsonResponse
    {
        $this->authorize('viewAny', EmployeeAttendance::class);

        $user = $this->user($request);
        $date = $request->attendanceDate();

        return $this->success($this->sheet($user, $date, [...$request->filters(), 'employee_ids' => $this->scope($user)]));
    }

    /** POST /attendance/employees {date, records: [{employee_id, status, check_in?, check_out?, remarks?}]} (attendance.create + employees.view) */
    public function store(StoreEmployeeAttendanceRequest $request): JsonResponse
    {
        $date = $request->attendanceDate();
        $this->authorize('record', [EmployeeAttendance::class, $date]);

        $user = $this->user($request);
        $summary = $this->attendance->record($date, $request->records(), $user);

        return $this->success(
            $this->sheet($user, $date, ['employee_ids' => $this->scope($user)]),
            "Attendance saved ({$summary['created']} new, {$summary['updated']} updated, {$summary['unchanged']} unchanged).",
            200,
            $summary,
        );
    }

    /** GET /attendance/employees/monthly?month=YYYY-MM&department_id=&instructors_only= (attendance.view) */
    public function monthly(EmployeeAttendanceMonthlyRequest $request): JsonResponse
    {
        $this->authorize('viewAny', EmployeeAttendance::class);

        $user = $this->user($request);

        return $this->success($this->attendance->monthly($request->month(), [...$request->filters(), 'employee_ids' => $this->scope($user)]));
    }

    /** GET /attendance/employees/monthly/export?month=&department_id=&instructors_only=&format=xlsx|pdf (attendance.export) */
    public function export(EmployeeAttendanceMonthlyRequest $request): Response
    {
        $this->authorize('export', EmployeeAttendance::class);

        $user = $this->user($request);

        return $this->attendance->export(
            $request->month(),
            [...$request->filters(), 'employee_ids' => $this->scope($user)],
            $request->exportFormat(),
        );
    }

    /**
     * @param  array{department_id?: int|null, instructors_only?: bool, employee_ids?: list<int>|null}  $filters
     * @return array<string, mixed>
     */
    private function sheet(User $user, CarbonImmutable $date, array $filters): array
    {
        $sheet = $this->attendance->sheet($date, $filters);

        $canRecord = ! $date->startOfDay()->gt(CarbonImmutable::today())
            && $user->can('record', [EmployeeAttendance::class, $date]);

        $sheet['can'] = [
            'record' => $canRecord,
            'edit' => $canRecord && $user->can('update', EmployeeAttendance::class),
            'manage' => $user->can('manage', EmployeeAttendance::class),
            'export' => $user->can('export', EmployeeAttendance::class),
            'view_all' => $user->can('viewAll', EmployeeAttendance::class),
        ];

        return $sheet;
    }

    /**
     * Employees whose attendance the user may see: null = everyone, otherwise
     * only the employee linked to their login (none when there is no link).
     *
     * @return list<int>|null
     */
    private function scope(User $user): ?array
    {
        if ($user->can('viewAll', EmployeeAttendance::class)) {
            return null;
        }

        $employeeId = $user->employee?->getKey();

        return $employeeId === null ? [] : [(int) $employeeId];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
