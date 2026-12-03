<?php

namespace App\Http\Requests\Api\V1\Academic;

use App\Services\Academic\PromotionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/promotions/validate?code=&course_id=[&date=Y-m-d] — checks whether
 * a promotion code can be applied to a course (on the given day, default today).
 */
class ValidatePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => PromotionService::normalizeCode($this->input('code'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30'],
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'course_id.exists' => 'The selected course does not exist.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['course_id' => 'course'];
    }
}
