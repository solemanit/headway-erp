<?php

namespace App\Http\Resources\V1\Accounting;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Chart-of-accounts node. `balance` (normal side, string) is only present when
 * the controller supplied it (GET /accounts/{account}).
 *
 * @property Account $resource
 */
class AccountResource extends JsonResource
{
    private ?string $balance = null;

    public function withBalance(string $balance): static
    {
        $this->balance = $balance;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $account = $this->resource;
        $user = $request->user();

        return [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'label' => $account->code.' · '.$account->name,
            'type' => $account->type->value,
            'type_label' => $account->type->label(),
            'sub_type' => $account->sub_type?->value,
            'sub_type_label' => $account->sub_type?->label(),
            'normal_balance' => $account->type->normalBalance(),
            'parent_id' => $account->parent_id,
            'parent' => $this->whenLoaded('parent', fn () => $account->parent === null ? null : [
                'id' => $account->parent->id,
                'code' => $account->parent->code,
                'name' => $account->parent->name,
            ]),
            'is_group' => $account->is_group,
            'is_system' => $account->is_system,
            'is_active' => $account->is_active,
            'is_postable' => $account->isPostable(),
            'is_cash_like' => $account->isCashLike(),
            'description' => $account->description,
            'children_count' => $this->whenCounted('children'),
            'lines_count' => $this->whenCounted('lines'),
            'balance' => $this->when($this->balance !== null, fn () => $this->balance),
            'created_at' => $account->created_at?->toIso8601String(),
            'updated_at' => $account->updated_at?->toIso8601String(),
            'can' => $this->when($user !== null, fn () => [
                'edit' => $user->can('update', $account),
                'delete' => $user->can('delete', $account) && ! $account->is_system
                    && (int) ($account->children_count ?? 0) === 0 && (int) ($account->lines_count ?? 0) === 0,
            ]),
        ];
    }
}
