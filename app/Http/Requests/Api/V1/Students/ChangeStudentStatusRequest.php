<?php

namespace App\Http\Requests\Api\V1\Students;

use App\Enums\StudentStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/v1/students/{student}/status — {status, reason?}; a reason is required to suspend or deactivate. */
class ChangeStudentStatusRequest extends FormRequest
{
    /** Statuses that need a recorded reason. */
    public const array REASON_REQUIRED_FOR = [StudentStatus::Suspended, StudentStatus::Inactive];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(StudentStatus::class)],
            'reason' => [
                Rule::requiredIf(fn (): bool => in_array($this->requestedStatus(), self::REASON_REQUIRED_FOR, true)),
                'nullable',
                'string',
                'max:500',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'A reason is required when suspending or deactivating a student.',
        ];
    }

    public function status(): StudentStatus
    {
        return StudentStatus::from($this->string('status')->toString());
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->validated('reason'));

        return $reason !== '' ? $reason : null;
    }

    private function requestedStatus(): ?StudentStatus
    {
        $status = $this->input('status');

        return is_string($status) ? StudentStatus::tryFrom($status) : null;
    }
}
