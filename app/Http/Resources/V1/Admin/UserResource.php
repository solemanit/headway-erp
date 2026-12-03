<?php

namespace App\Http\Resources\V1\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user account in the administration screens.
 *
 * @property User $resource
 */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $actor = $request->user();
        $isSelf = $actor !== null && $actor->is($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_url' => $user->avatar_url,
            'status' => $user->status->value,
            'status_label' => $user->status->label(),
            'roles' => $this->whenLoaded('roles', fn () => $user->roles->pluck('name')->sort()->values()->all()),
            'is_super_admin' => $this->whenLoaded('roles', fn () => $user->isSuperAdmin()),
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'last_login_ip' => $user->last_login_ip,
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
            'deleted_at' => $user->deleted_at?->toIso8601String(),
            'can' => $this->when($actor !== null, fn () => [
                'edit' => $actor->can('update', $user),
                'delete' => ! $isSelf && $actor->can('delete', $user),
                'manage' => ! $isSelf && $actor->can('manage', $user),
                'assign_roles' => ! $isSelf && $actor->can('manage', $user),
            ]),
        ];
    }
}
