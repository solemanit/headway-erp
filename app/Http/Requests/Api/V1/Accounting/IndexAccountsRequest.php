<?php

namespace App\Http\Requests\Api\V1\Accounting;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/accounts — ?search= (code or name), filter[type], filter[sub_type],
 * filter[is_group], filter[is_active], filter[is_system], filter[parent_id],
 * sort=code|name|type|created_at (prefix "-" for descending), per_page.
 */
class IndexAccountsRequest extends FormRequest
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
            'filter.type' => ['nullable', 'string', Rule::in(AccountType::values())],
            'filter.sub_type' => ['nullable', 'string', Rule::in(AccountSubType::values())],
            'filter.is_group' => ['nullable', Rule::in(['0', '1', 'true', 'false', 0, 1, true, false])],
            'filter.is_active' => ['nullable', Rule::in(['0', '1', 'true', 'false', 0, 1, true, false])],
            'filter.is_system' => ['nullable', Rule::in(['0', '1', 'true', 'false', 0, 1, true, false])],
            'filter.parent_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
