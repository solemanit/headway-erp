<?php

namespace App\Http\Resources\V1\HR;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Select-box option: {id, label: "EMP-0001 · Name · Designation", employee_code,
 * name, designation, department_id, is_instructor}.
 *
 * @property Employee $resource
 */
class EmployeeOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $employee = $this->resource;
        $designation = $employee->relationLoaded('designation') ? $employee->designation?->name : null;

        return [
            'id' => $employee->id,
            'label' => implode(' · ', array_filter([$employee->employee_code, $employee->name, $designation], fn (?string $part) => $part !== null && $part !== '')),
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'designation' => $designation,
            'department_id' => $employee->department_id,
            'is_instructor' => $employee->is_instructor,
        ];
    }
}
