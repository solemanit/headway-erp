<?php

namespace App\Services\Attendance;

use App\Enums\EmployeeAttendanceStatus;
use App\Enums\EmploymentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAttendance;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Documents\PdfService;
use App\Support\ExportResponder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff attendance per day (unique per employee and date).
 *
 * Filters used by every method:
 *   department_id   ?int   only this department
 *   instructors_only bool  only employees flagged as instructors
 *   employee_ids    ?list<int>  restrict to these employees (null = everyone;
 *                              set by the controller for users who may only
 *                              see their own attendance)
 *
 * Recording rules: the date is not in the future; every employee is active
 * and had joined by that date; check-out is after check-in; absent, leave and
 * holiday carry no check-in/out times; changing an existing mark requires
 * attendance.edit (permissions and the 7-day lock: EmployeeAttendancePolicy).
 */
class EmployeeAttendanceService
{
    /** Codes used in registers and exports. */
    public const array STATUS_CODES = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'half_day' => 'H', 'leave' => 'LV', 'holiday' => 'HD'];

    /** Statuses that never carry check-in / check-out times. */
    public const array STATUSES_WITHOUT_TIMES = ['absent', 'leave', 'holiday'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PdfService $pdf,
    ) {}

    /**
     * Active employees (joined on or before the date) with their attendance on that date.
     *
     * @param  array{department_id?: int|null, instructors_only?: bool, employee_ids?: list<int>|null}  $filters
     * @return array<string, mixed>
     */
    public function sheet(CarbonImmutable $date, array $filters): array
    {
        $employees = $this->employees($filters)
            ->where('employment_status', EmploymentStatus::Active->value)
            ->where(fn (Builder $query) => $query->whereNull('joining_date')->orWhere('joining_date', '<=', $date->toDateString()))
            ->orderBy('name')
            ->orderBy('employee_code')
            ->get();

        $records = EmployeeAttendance::query()
            ->with('recorder:id,name')
            ->where('attendance_date', $date->toDateString())
            ->whereIn('employee_id', $employees->modelKeys())
            ->get()
            ->keyBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($records): array {
            /** @var EmployeeAttendance|null $record */
            $record = $records->get($employee->id);

            return [
                'employee' => $this->employee($employee),
                'status' => $record?->status->value,
                'status_label' => $record?->status->label(),
                'check_in' => self::displayTime($record?->check_in),
                'check_out' => self::displayTime($record?->check_out),
                'remarks' => $record?->remarks,
                'recorded_by' => $record?->recorder === null ? null : ['id' => $record->recorder->id, 'name' => $record->recorder->name],
                'recorded_at' => $record?->updated_at?->toIso8601String(),
            ];
        })->values()->all();

        $marked = array_values(array_filter(array_column($rows, 'status')));

        return [
            'date' => $date->toDateString(),
            'weekday' => AttendanceCalendar::weekday($date),
            'is_future' => $date->startOfDay()->gt(CarbonImmutable::today()),
            'is_locked' => AttendanceLock::isLocked($date),
            'rows' => $rows,
            'counts' => [
                'total' => count($rows),
                'unmarked' => count($rows) - count($marked),
                ...AttendanceSummary::employeeTotals($marked),
            ],
        ];
    }

    /**
     * Bulk upsert of one day's staff attendance, in one transaction.
     *
     * @param  list<array{employee_id: int, status: string, check_in?: string|null, check_out?: string|null, remarks?: string|null}>  $records
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function record(CarbonImmutable $date, array $records, User $user): array
    {
        if ($date->startOfDay()->gt(CarbonImmutable::today())) {
            throw new BusinessRuleException('Attendance cannot be recorded for a future date.', 422, ['date' => ['The date cannot be in the future.']], 'future_date');
        }

        return DB::transaction(function () use ($date, $records, $user): array {
            $employees = Employee::query()
                ->whereKey(array_column($records, 'employee_id'))
                ->get(['id', 'employee_code', 'name', 'employment_status', 'joining_date'])
                ->keyBy('id');

            $errors = [];
            foreach ($records as $index => $record) {
                $employee = $employees->get((int) $record['employee_id']);
                if ($employee === null) {
                    $errors["records.{$index}.employee_id"] = ['The selected employee does not exist.'];
                } elseif ($employee->employment_status !== EmploymentStatus::Active) {
                    $errors["records.{$index}.employee_id"] = ["{$employee->employee_code} {$employee->name} is {$employee->employment_status->label()}; attendance can only be recorded for active employees."];
                } elseif ($employee->joining_date !== null && $employee->joining_date->toDateString() > $date->toDateString()) {
                    $errors["records.{$index}.employee_id"] = ["{$employee->employee_code} {$employee->name} joined on {$employee->joining_date->toDateString()}."];
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some attendance records are invalid.', 422, $errors, 'invalid_attendance_records');
            }

            $existing = EmployeeAttendance::query()
                ->where('attendance_date', $date->toDateString())
                ->whereIn('employee_id', $employees->modelKeys())
                ->lockForUpdate()
                ->get()
                ->keyBy('employee_id');

            $creates = [];
            $updates = [];
            $unchanged = 0;
            foreach ($records as $index => $record) {
                $employeeId = (int) $record['employee_id'];
                /** @var EmployeeAttendance|null $current */
                $current = $existing->get($employeeId);
                $attributes = $this->attributesFor($record);

                $checkIn = array_key_exists('check_in', $attributes) ? $attributes['check_in'] : self::time($current?->check_in);
                $checkOut = array_key_exists('check_out', $attributes) ? $attributes['check_out'] : self::time($current?->check_out);
                if ($checkIn !== null && $checkOut !== null && $checkOut <= $checkIn) {
                    $errors["records.{$index}.check_out"] = ['The check-out time must be after the check-in time.'];

                    continue;
                }

                if ($current === null) {
                    $creates[] = [
                        'employee_id' => $employeeId,
                        'attendance_date' => $date->toDateString(),
                        'check_in' => null,
                        'check_out' => null,
                        'remarks' => null,
                        ...$attributes,
                    ];

                    continue;
                }

                if ($this->differs($current, $attributes)) {
                    $updates[] = [$current, $attributes];
                } else {
                    $unchanged++;
                }
            }
            if ($errors !== []) {
                throw new BusinessRuleException('Some attendance records are invalid.', 422, $errors, 'invalid_attendance_records');
            }

            if ($updates !== []) {
                Gate::forUser($user)->authorize('update', EmployeeAttendance::class);
            }

            foreach ($creates as $attributes) {
                EmployeeAttendance::create([...$attributes, 'recorded_by' => $user->getKey()]);
            }
            foreach ($updates as [$current, $attributes]) {
                $current->fill([...$attributes, 'recorded_by' => $user->getKey()])->save();
            }

            $summary = ['created' => count($creates), 'updated' => count($updates), 'unchanged' => $unchanged];

            if ($summary['created'] + $summary['updated'] > 0) {
                $this->audit->log('attendance.employees_recorded', null, [], [], [
                    'date' => $date->toDateString(),
                    ...$summary,
                    'employee_ids' => array_values(array_unique(array_map(fn (array $record) => (int) $record['employee_id'], $records))),
                ]);
            }

            return $summary;
        }, 3);
    }

    /**
     * Monthly staff register: days of the month, per-employee daily statuses and
     * totals, and overall totals. Lists active employees (joined by month end)
     * plus anyone with attendance in the month.
     *
     * @param  array{department_id?: int|null, instructors_only?: bool, employee_ids?: list<int>|null}  $filters
     * @return array<string, mixed>
     */
    public function monthly(CarbonImmutable $month, array $filters): array
    {
        $from = $month->startOfMonth()->toDateString();
        $to = $month->endOfMonth()->toDateString();

        $withRecords = EmployeeAttendance::query()
            ->whereBetween('attendance_date', [$from, $to])
            ->distinct()
            ->pluck('employee_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $employees = $this->employees($filters, true)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $current) => $current
                    ->whereNull('employees.deleted_at')
                    ->where('employment_status', EmploymentStatus::Active->value)
                    ->where(fn (Builder $joined) => $joined->whereNull('joining_date')->orWhere('joining_date', '<=', $to)))
                ->orWhereIn('employees.id', $withRecords))
            ->orderBy('name')
            ->orderBy('employee_code')
            ->get();

        $records = EmployeeAttendance::query()
            ->whereBetween('attendance_date', [$from, $to])
            ->whereIn('employee_id', $employees->modelKeys())
            ->get(['id', 'employee_id', 'attendance_date', 'status'])
            ->groupBy('employee_id');

        $rows = $employees->map(function (Employee $employee) use ($records): array {
            /** @var Collection<int, EmployeeAttendance> $own */
            $own = $records->get($employee->id, new Collection);

            $statuses = [];
            foreach ($own->sortBy(fn (EmployeeAttendance $record) => $record->attendance_date->toDateString()) as $record) {
                $statuses[$record->attendance_date->toDateString()] = $record->status->value;
            }

            return [
                'employee' => $this->employee($employee),
                'statuses' => (object) $statuses,
                'totals' => AttendanceSummary::employeeTotals($statuses),
            ];
        })->values()->all();

        return [
            'month' => $month->format('Y-m'),
            'month_label' => $month->format('F Y'),
            'days' => AttendanceCalendar::monthDays($month),
            'employees' => $rows,
            'totals' => AttendanceSummary::employeeTotals($records->flatten(1)->map(fn (EmployeeAttendance $record) => $record->status)),
        ];
    }

    /**
     * XLSX or PDF download of the monthly staff register.
     *
     * @param  array{department_id?: int|null, instructors_only?: bool, employee_ids?: list<int>|null}  $filters
     */
    public function export(CarbonImmutable $month, array $filters, string $format): Response
    {
        $register = $this->monthly($month, $filters);
        $appliedFilters = $this->describeFilters($filters);

        if ($format === 'pdf') {
            return $this->pdf->render(
                'pdf.attendance.employee-monthly',
                ['title' => 'Staff Attendance Register', 'register' => $register, 'filters' => $appliedFilters, 'statusCodes' => self::STATUS_CODES],
                'staff-attendance-'.$register['month'],
                true,
                PdfService::LANDSCAPE,
            );
        }

        $columns = [
            ['key' => 'employee_code', 'label' => 'Code'],
            ['key' => 'name', 'label' => 'Employee'],
            ['key' => 'department', 'label' => 'Department'],
        ];
        foreach ($register['days'] as $day) {
            $columns[] = ['key' => 'day_'.$day['day'], 'label' => sprintf('%02d %s', $day['day'], ucfirst($day['weekday'])), 'align' => 'center'];
        }
        foreach (EmployeeAttendanceStatus::cases() as $status) {
            $columns[] = ['key' => $status->value, 'label' => $status->label(), 'format' => 'number'];
        }
        $columns[] = ['key' => 'marked', 'label' => 'Marked Days', 'format' => 'number'];

        $rows = array_map(function (array $row) use ($register): array {
            $statuses = (array) $row['statuses'];
            $line = [
                'employee_code' => $row['employee']['employee_code'],
                'name' => $row['employee']['name'],
                'department' => $row['employee']['department']['name'] ?? null,
            ];
            foreach ($register['days'] as $day) {
                $status = $statuses[$day['date']] ?? null;
                $line['day_'.$day['day']] = $status === null ? null : self::STATUS_CODES[$status];
            }

            return [...$line, ...$row['totals']];
        }, $register['employees']);

        return ExportResponder::download('xlsx', 'Staff Attendance '.$register['month_label'], $columns, $rows, ['filters' => $appliedFilters]);
    }

    /**
     * @param  array{department_id?: int|null, instructors_only?: bool, employee_ids?: list<int>|null}  $filters
     * @return Builder<Employee>
     */
    private function employees(array $filters, bool $withTrashed = false): Builder
    {
        $query = $withTrashed ? Employee::withTrashed() : Employee::query();

        return $query
            ->with(['department:id,name', 'designation:id,name'])
            ->when(($filters['department_id'] ?? null) !== null, fn (Builder $q) => $q->where('department_id', $filters['department_id']))
            ->when((bool) ($filters['instructors_only'] ?? false), fn (Builder $q) => $q->where('is_instructor', true))
            ->when(array_key_exists('employee_ids', $filters) && $filters['employee_ids'] !== null, fn (Builder $q) => $q->whereKey($filters['employee_ids']));
    }

    /**
     * @param  array{status: string, check_in?: string|null, check_out?: string|null, remarks?: string|null}  $record
     * @return array<string, mixed>
     */
    private function attributesFor(array $record): array
    {
        $status = EmployeeAttendanceStatus::from($record['status']);
        $attributes = ['status' => $status];

        if (in_array($status->value, self::STATUSES_WITHOUT_TIMES, true)) {
            $attributes['check_in'] = null;
            $attributes['check_out'] = null;
        } else {
            foreach (['check_in', 'check_out'] as $key) {
                if (array_key_exists($key, $record)) {
                    $attributes[$key] = self::time($record[$key]);
                }
            }
        }

        if (array_key_exists('remarks', $record)) {
            $remarks = is_string($record['remarks']) ? trim($record['remarks']) : null;
            $attributes['remarks'] = $remarks === null || $remarks === '' ? null : $remarks;
        }

        return $attributes;
    }

    /** @param  array<string, mixed>  $attributes */
    private function differs(EmployeeAttendance $current, array $attributes): bool
    {
        if ($current->status !== $attributes['status']) {
            return true;
        }

        foreach (['check_in', 'check_out'] as $key) {
            if (array_key_exists($key, $attributes) && self::time($current->{$key}) !== $attributes[$key]) {
                return true;
            }
        }

        return array_key_exists('remarks', $attributes) && $current->remarks !== $attributes['remarks'];
    }

    /** @return array<string, mixed> */
    private function employee(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'is_instructor' => $employee->is_instructor,
            'employment_status' => $employee->employment_status->value,
            'department' => $employee->department === null ? null : ['id' => $employee->department->id, 'name' => $employee->department->name],
            'designation' => $employee->designation === null ? null : ['id' => $employee->designation->id, 'name' => $employee->designation->name],
        ];
    }

    /**
     * @param  array{department_id?: int|null, instructors_only?: bool, employee_ids?: list<int>|null}  $filters
     * @return array<string, string>
     */
    private function describeFilters(array $filters): array
    {
        $described = [];
        if (($filters['department_id'] ?? null) !== null) {
            $described['Department'] = (string) Department::withTrashed()->whereKey($filters['department_id'])->value('name');
        }
        if ((bool) ($filters['instructors_only'] ?? false)) {
            $described['Employees'] = 'Instructors only';
        }

        return $described;
    }

    /** Normalized H:i:s (or null). */
    private static function time(?string $value): ?string
    {
        return $value === null || $value === '' ? null : CarbonImmutable::parse($value)->format('H:i:s');
    }

    /** "09:05:00" → "09:05". */
    private static function displayTime(?string $value): ?string
    {
        return $value === null || $value === '' ? null : substr($value, 0, 5);
    }
}
