<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\LoginStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/login-activities — ?search=(email or IP)&filter[user_id]=&filter[status]=
 * &filter[email]=&filter[date_from]=Y-m-d&filter[date_to]=Y-m-d&sort=-created_at&per_page=
 */
class IndexLoginActivitiesRequest extends FormRequest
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
            'filter' => ['nullable', 'array'],
            'filter.user_id' => ['nullable', 'integer', 'min:1'],
            'filter.status' => ['nullable', 'string', Rule::in(LoginStatus::values())],
            'filter.email' => ['nullable', 'string', 'max:255'],
            'filter.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.date_from'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
