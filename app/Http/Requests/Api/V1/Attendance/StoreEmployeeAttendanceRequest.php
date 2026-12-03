<?php

namespace App\Http\Requests\Api\V1\Attendance;

use App\Enums\EmployeeAttendanceStatus;
use App\Services\Attendance\EmployeeAttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /api/v1/attendance/employees
 * {date: Y-m-d (not in the future), records: [{employee_id, status, check_in?: H:i, check_out?: H:i, remarks?}]}
 *
 * check_out must be after check_in; absent, leave and holiday take no times.
 * Fields left out of a record keep their existing values (send null to clear).
 */
class StoreEmployeeAttendanceRequest extends FormRequest
{
    public const int MAX_RECORDS = 500;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'records' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECORDS],
            'records.*' => ['required', 'array'],
            'records.*.employee_id' => ['required', 'integer', 'distinct', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'records.*.status' => ['required', Rule::enum(EmployeeAttendanceStatus::class)],
            'records.*.check_in' => ['nullable', 'date_format:H:i,H:i:s'],
            'records.*.check_out' => ['nullable', 'date_format:H:i,H:i:s'],
            'records.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date.before_or_equal' => 'Attendance cannot be recorded for a future date.',
            'records.*.employee_id.distinct' => 'Each employee may appear only once.',
            'records.*.employee_id.exists' => 'The selected employee does not exist.',
            'records.*.check_in.date_format' => 'The check-in time must be in the format HH:MM.',
            'records.*.check_out.date_format' => 'The check-out time must be in the format HH:MM.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ((array) $this->input('records', []) as $index => $record) {
                    if (! is_array($record) || $validator->errors()->hasAny(["records.{$index}.status", "records.{$index}.check_in", "records.{$index}.check_out"])) {
                        continue;
                    }

                    $status = $record['status'] ?? null;
                    $checkIn = $record['check_in'] ?? null;
                    $checkOut = $record['check_out'] ?? null;

                    if (in_array($status, EmployeeAttendanceService::STATUSES_WITHOUT_TIMES, true) && (filled($checkIn) || filled($checkOut))) {
                        $validator->errors()->add("records.{$index}.check_in", 'Check-in and check-out times cannot be given for absent, leave or holiday.');

                        continue;
                    }

                    if (filled($checkIn) && filled($checkOut)
                        && CarbonImmutable::parse((string) $checkOut)->format('H:i:s') <= CarbonImmutable::parse((string) $checkIn)->format('H:i:s')) {
                        $validator->errors()->add("records.{$index}.check_out", 'The check-out time must be after the check-in time.');
                    }
                }
            },
        ];
    }

    public function attendanceDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->string('date')->toString());
    }

    /** @return list<array{employee_id: int, status: string, check_in?: string|null, check_out?: string|null, remarks?: string|null}> */
    public function records(): array
    {
        $records = [];
        foreach (array_values((array) $this->validated('records')) as $record) {
            $item = ['employee_id' => (int) $record['employee_id'], 'status' => (string) $record['status']];
            foreach (['check_in', 'check_out', 'remarks'] as $key) {
                if (array_key_exists($key, $record)) {
                    $item[$key] = $record[$key];
                }
            }
            $records[] = $item;
        }

        return $records;
    }
}
