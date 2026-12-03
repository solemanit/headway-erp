<?php

namespace App\Http\Requests\Api\V1\Attendance;

use App\Enums\StudentAttendanceStatus;
use App\Models\Batch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/attendance/students
 * {batch_id, date: Y-m-d (not in the future), records: [{enrollment_id, status, remarks?}]}
 *
 * A record without "remarks" keeps the existing remarks; send null to clear them.
 */
class StoreStudentAttendanceRequest extends FormRequest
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
            'batch_id' => ['required', 'integer', Rule::exists('batches', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'records' => ['required', 'array', 'min:1', 'max:'.self::MAX_RECORDS],
            'records.*' => ['required', 'array'],
            'records.*.enrollment_id' => ['required', 'integer', 'min:1', 'distinct'],
            'records.*.status' => ['required', Rule::enum(StudentAttendanceStatus::class)],
            'records.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date.before_or_equal' => 'Attendance cannot be recorded for a future date.',
            'records.*.enrollment_id.distinct' => 'Each enrollment may appear only once.',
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

    /** @return list<array{enrollment_id: int, status: string, remarks?: string|null}> */
    public function records(): array
    {
        $records = [];
        foreach (array_values((array) $this->validated('records')) as $record) {
            $item = ['enrollment_id' => (int) $record['enrollment_id'], 'status' => (string) $record['status']];
            if (array_key_exists('remarks', $record)) {
                $item['remarks'] = $record['remarks'];
            }
            $records[] = $item;
        }

        return $records;
    }
}
