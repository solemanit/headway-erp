<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Enums\BatchStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** POST /api/v1/batches/{batch}/status {status: upcoming|running|completed|cancelled} */
class BatchStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(BatchStatus::class)],
        ];
    }

    public function status(): BatchStatus
    {
        return BatchStatus::from($this->string('status')->toString());
    }
}
