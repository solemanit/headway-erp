<?php

namespace App\Http\Resources\V1\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Select-box option for a user: {id, label, name, email}.
 *
 * @property User $resource
 */
class UserOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->id,
            'label' => $user->name.' · '.$user->email,
            'name' => $user->name,
            'email' => $user->email,
        ];
    }
}
