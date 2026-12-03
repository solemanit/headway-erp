<?php

namespace App\Http\Requests\Api\V1\Attendance;

use App\Models\Batch;
use App\Services\Attendance\AttendanceCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/attendance/students/monthly?batch_id=&month=YYYY-MM
 * GET /api/v1/attendance/students/monthly/export?batch_id=&month=YYYY-MM&format=xlsx|pdf
 */
class StudentAttendanceMonthlyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'batch_id' => ['required', 'integer', Rule::exists('batches', 'id')->whereNull('deleted_at')],
            'month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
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

    public function batch(): Batch
    {
        return Batch::query()->findOrFail($this->integer('batch_id'));
    }

    public function month(): CarbonImmutable
    {
        return AttendanceCalendar::parseMonth($this->string('month')->toString());
    }

    public function exportFormat(): string
    {
        return $this->filled('format') ? $this->string('format')->toString() : 'xlsx';
    }
}
