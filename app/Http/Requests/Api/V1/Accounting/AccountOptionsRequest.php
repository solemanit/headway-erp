<?php

namespace App\Http\Requests\Api\V1\Accounting;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/accounts/options — active accounts (max 50):
 * ?search=&postable=1 (non-group only)&cash_like=1 (cash, bank, mobile wallet)&type=
 * &sub_type= (one value or a comma list, e.g. bank,mobile_wallet)&is_group=0|1.
 */
class AccountOptionsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('sub_type'))) {
            $values = array_values(array_filter(array_map('trim', explode(',', $this->input('sub_type'))), fn (string $value): bool => $value !== ''));
            $this->merge(['sub_type' => $values === [] ? null : $values]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'postable' => ['nullable', 'boolean'],
            'cash_like' => ['nullable', 'boolean'],
            'type' => ['nullable', 'string', Rule::in(AccountType::values())],
            'sub_type' => ['nullable', 'array', 'max:20'],
            'sub_type.*' => ['string', Rule::in(AccountSubType::values())],
            'is_group' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array{search: string|null, postable: bool, cash_like: bool, type: string|null, sub_type: list<string>|null, is_group: bool|null}
     */
    public function filters(): array
    {
        return [
            'search' => $this->filled('search') ? $this->string('search')->trim()->toString() : null,
            'postable' => $this->boolean('postable'),
            'cash_like' => $this->boolean('cash_like'),
            'type' => $this->filled('type') ? $this->string('type')->toString() : null,
            'sub_type' => $this->filled('sub_type') ? array_values(array_map('strval', (array) $this->input('sub_type'))) : null,
            'is_group' => $this->filled('is_group') ? $this->boolean('is_group') : null,
        ];
    }
}
