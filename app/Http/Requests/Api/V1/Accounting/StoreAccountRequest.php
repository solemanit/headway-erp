<?php

namespace App\Http\Requests\Api\V1\Accounting;

use App\Enums\AccountSubType;
use App\Enums\AccountType;
use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/v1/accounts. Structural rules (parent is a group of the same type,
 * sub-type matches the type) are enforced by AccountService.
 */
class StoreAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9.\-]*$/', Rule::unique('accounts', 'code')->ignore($this->accountId())],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'is_group' => ['sometimes', 'boolean'],
            'sub_type' => ['nullable', Rule::requiredIf(fn (): bool => ! $this->isGroup()), Rule::enum(AccountSubType::class)],
            'parent_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.regex' => 'The code may only contain letters, digits, dots and dashes.',
            'sub_type.required' => 'The sub type field is required for posting accounts.',
        ];
    }

    /**
     * @return array{code: string, name: string, type: string, sub_type: string|null, parent_id: int|null, is_group: bool, is_active: bool, description: string|null}
     */
    public function accountData(): array
    {
        /** @var Account|null $account */
        $account = $this->route('account');

        return [
            'code' => $this->string('code')->toString(),
            'name' => $this->string('name')->trim()->toString(),
            'type' => $this->string('type')->toString(),
            'sub_type' => $this->filled('sub_type') ? $this->string('sub_type')->toString() : null,
            'parent_id' => $this->filled('parent_id') ? $this->integer('parent_id') : null,
            'is_group' => $this->isGroup(),
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : ($account?->is_active ?? true),
            'description' => $this->filled('description') ? $this->string('description')->trim()->toString() : null,
        ];
    }

    /** The submitted group flag; on update it defaults to the account's current flag. */
    private function isGroup(): bool
    {
        if ($this->has('is_group')) {
            return $this->boolean('is_group');
        }

        $account = $this->route('account');

        return $account instanceof Account && $account->is_group;
    }

    private function accountId(): ?int
    {
        $account = $this->route('account');

        return $account instanceof Account ? $account->getKey() : null;
    }
}
