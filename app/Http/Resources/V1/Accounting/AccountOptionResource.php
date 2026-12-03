<?php

namespace App\Http\Resources\V1\Accounting;

use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Select-box option for an account: {id, label: "1110 · Cash in Hand", code, name, type, sub_type, is_group}.
 *
 * @property Account $resource
 */
class AccountOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $account = $this->resource;

        return [
            'id' => $account->id,
            'label' => $account->code.' · '.$account->name,
            'code' => $account->code,
            'name' => $account->name,
            'type' => $account->type->value,
            'sub_type' => $account->sub_type?->value,
            'is_group' => $account->is_group,
        ];
    }
}
