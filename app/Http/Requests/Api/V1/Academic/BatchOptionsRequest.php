<?php

namespace App\Http\Requests\Api\V1\Academic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/batches/options?search=&course_id=&for_attendance=1
 *
 * Default: open batches (upcoming, running) for enrollment/assignment forms.
 * for_attendance=1: running and completed batches the user may take
 * attendance for (only their own batches without batches.edit).
 */
class BatchOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'course_id' => ['nullable', 'integer', 'min:1'],
            'for_attendance' => ['nullable', 'in:0,1,true,false'],
        ];
    }

    public function search(): string
    {
        return $this->string('search')->trim()->toString();
    }

    public function courseId(): ?int
    {
        return $this->filled('course_id') ? $this->integer('course_id') : null;
    }

    public function forAttendance(): bool
    {
        return filter_var($this->input('for_attendance', false), FILTER_VALIDATE_BOOLEAN);
    }
}
