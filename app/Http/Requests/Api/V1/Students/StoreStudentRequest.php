<?php

namespace App\Http\Requests\Api\V1\Students;

use App\Enums\StudentStatus;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/students (multipart when a photo is attached).
 * registration_date defaults to today and status to active; confirm_duplicate=1
 * registers even when a student with the same name and phone already exists.
 */
class StoreStudentRequest extends StudentFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->profileRules(),
            'status' => ['nullable', Rule::enum(StudentStatus::class)],
        ];
    }

    /**
     * Columns for StudentService::register() (null registration_date / status
     * fall back to today / active there).
     *
     * @return array<string, string|null>
     */
    public function studentData(): array
    {
        return [
            ...$this->profileData(),
            'registration_date' => $this->text('registration_date'),
            'status' => $this->text('status'),
        ];
    }
}
