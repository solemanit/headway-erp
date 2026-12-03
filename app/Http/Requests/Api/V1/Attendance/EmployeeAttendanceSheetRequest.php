<?php

namespace App\Http\Requests\Api\V1\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** GET /api/v1/attendance/employees?date=Y-m-d&department_id=&instructors_only=1 */
class EmployeeAttendanceSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'instructors_only' => ['nullable', 'in:0,1,true,false'],
        ];
    }

    public function attendanceDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->string('date')->toString());
    }

    /** @return array{department_id: int|null, instructors_only: bool} */
    public function filters(): array
    {
        return [
            'department_id' => $this->filled('department_id') ? $this->integer('department_id') : null,
            'instructors_only' => filter_var($this->input('instructors_only', false), FILTER_VALIDATE_BOOLEAN),
        ];
    }
}
