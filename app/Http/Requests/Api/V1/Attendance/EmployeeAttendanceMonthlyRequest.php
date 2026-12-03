<?php

namespace App\Http\Requests\Api\V1\Attendance;

use App\Services\Attendance\AttendanceCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/attendance/employees/monthly?month=YYYY-MM&department_id=&instructors_only=1
 * GET /api/v1/attendance/employees/monthly/export?…&format=xlsx|pdf
 */
class EmployeeAttendanceMonthlyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'instructors_only' => ['nullable', 'in:0,1,true,false'],
            'format' => ['nullable', 'string', 'in:xlsx,pdf'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'month.regex' => 'The month must be in the format YYYY-MM.',
        ];
    }

    public function month(): CarbonImmutable
    {
        return AttendanceCalendar::parseMonth($this->string('month')->toString());
    }

    /** @return array{department_id: int|null, instructors_only: bool} */
    public function filters(): array
    {
        return [
            'department_id' => $this->filled('department_id') ? $this->integer('department_id') : null,
            'instructors_only' => filter_var($this->input('instructors_only', false), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public function exportFormat(): string
    {
        return $this->filled('format') ? $this->string('format')->toString() : 'xlsx';
    }
}
