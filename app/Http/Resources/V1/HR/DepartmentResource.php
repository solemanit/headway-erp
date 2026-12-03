<?php

namespace App\Http\Resources\V1\HR;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Department $resource
 */
class DepartmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $department = $this->resource;
        $user = $request->user();

        return [
            'id' => $department->id,
            'name' => $department->name,
            'code' => $department->code,
            'description' => $department->description,
            'is_active' => $department->is_active,
            'employees_count' => $this->whenCounted('employees'),
            'designations_count' => $this->whenCounted('designations'),
            'created_at' => $department->created_at?->toIso8601String(),
            'updated_at' => $department->updated_at?->toIso8601String(),
            'can' => $this->when($user !== null, fn () => [
                'edit' => $user->can('update', $department),
                'delete' => $user->can('delete', $department),
            ]),
        ];
    }
}
