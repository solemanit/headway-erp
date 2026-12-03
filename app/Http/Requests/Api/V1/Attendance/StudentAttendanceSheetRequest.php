<?php

namespace App\Http\Requests\Api\V1\Attendance;

use App\Models\Batch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** GET /api/v1/attendance/students?batch_id=&date=Y-m-d */
class StudentAttendanceSheetRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function batch(): Batch
    {
        return Batch::query()->findOrFail($this->integer('batch_id'));
    }

    public function attendanceDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->string('date')->toString());
    }
}
