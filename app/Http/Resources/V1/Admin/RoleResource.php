<?php

namespace App\Http\Resources\V1\Admin;

use App\Services\Admin\RoleService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/**
 * A role with its counts and (when loaded) permission names.
 *
 * @property Role $resource
 */
class RoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $role = $this->resource;
        $isSystem = RoleService::isSystemRole($role);
        $isSuperAdmin = RoleService::isSuperAdminRole($role);

        $actor = $request->user();

        return [
            'id' => $role->getKey(),
            'name' => $role->name,
            'is_system' => $isSystem,
            'is_super_admin' => $isSuperAdmin,
            'users_count' => $this->whenCounted('users'),
            'permissions_count' => $this->whenCounted('permissions'),
            'permissions' => $this->whenLoaded('permissions', fn () => $role->permissions->pluck('name')->sort()->values()->all()),
            'created_at' => $role->created_at?->toIso8601String(),
            'updated_at' => $role->updated_at?->toIso8601String(),
            'can' => $this->when($actor !== null, fn () => [
                'edit' => ! $isSystem && $actor->can('update', $role),
                'delete' => ! $isSystem && $actor->can('delete', $role),
                'manage_permissions' => ! $isSuperAdmin && $actor->can('updatePermissions', [$role, []]),
            ]),
        ];
    }
}
