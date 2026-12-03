<?php

namespace App\Http\Requests\Api\V1\Accounting;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/v1/accounts/tree — ?with_balances=1&as_of=Y-m-d&include_inactive=0.
 */
class AccountTreeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'with_balances' => ['nullable', 'boolean'],
            'as_of' => ['nullable', 'date_format:Y-m-d'],
            'include_inactive' => ['nullable', 'boolean'],
        ];
    }

    public function withBalances(): bool
    {
        return $this->boolean('with_balances');
    }

    public function asOf(): ?string
    {
        return $this->filled('as_of') ? $this->string('as_of')->toString() : null;
    }

    public function includeInactive(): bool
    {
        return $this->has('include_inactive') ? $this->boolean('include_inactive') : true;
    }
}
