<?php

namespace App\Http\Resources\V1\HR;

use App\Models\Designation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Designation $resource
 */
class DesignationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $designation = $this->resource;
        $user = $request->user();

        return [
            'id' => $designation->id,
            'department_id' => $designation->department_id,
            'department' => $this->whenLoaded('department', fn () => $designation->department === null ? null : [
                'id' => $designation->department->id,
                'name' => $designation->department->name,
                'code' => $designation->department->code,
            ]),
            'name' => $designation->name,
            'description' => $designation->description,
            'is_active' => $designation->is_active,
            'employees_count' => $this->whenCounted('employees'),
            'created_at' => $designation->created_at?->toIso8601String(),
            'updated_at' => $designation->updated_at?->toIso8601String(),
            'can' => $this->when($user !== null, fn () => [
                'edit' => $user->can('update', $designation),
                'delete' => $user->can('delete', $designation),
            ]),
        ];
    }
}
