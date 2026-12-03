<?php

namespace App\Http\Resources\V1\HR;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An employee. Salary type, basic salary, bank details and the national ID are
 * included only for users holding employees.edit (EmployeePolicy::viewSensitive).
 * The photo is a private file served by GET /employees/{id}/photo.
 *
 * @property Employee $resource
 */
class EmployeeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $employee = $this->resource;
        $user = $request->user();
        $sensitive = $user !== null && $user->can('viewSensitive', Employee::class);

        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'gender' => $employee->gender?->value,
            'gender_label' => $employee->gender?->label(),
            'date_of_birth' => $employee->date_of_birth?->toDateString(),
            'address' => $employee->address,
            'photo_url' => self::photoUrl($employee),
            'joining_date' => $employee->joining_date?->toDateString(),
            'employment_type' => $employee->employment_type->value,
            'employment_type_label' => $employee->employment_type->label(),
            'employment_status' => $employee->employment_status->value,
            'employment_status_label' => $employee->employment_status->label(),
            'is_instructor' => $employee->is_instructor,
            'department_id' => $employee->department_id,
            'department' => $this->whenLoaded('department', fn () => $employee->department === null ? null : [
                'id' => $employee->department->id,
                'name' => $employee->department->name,
                'code' => $employee->department->code,
            ]),
            'designation_id' => $employee->designation_id,
            'designation' => $this->whenLoaded('designation', fn () => $employee->designation === null ? null : [
                'id' => $employee->designation->id,
                'name' => $employee->designation->name,
            ]),
            'user_id' => $employee->user_id,
            'user' => $this->whenLoaded('user', fn () => $employee->user === null ? null : [
                'id' => $employee->user->id,
                'name' => $employee->user->name,
                'email' => $employee->user->email,
                'status' => $employee->user->status->value,
            ]),
            'notes' => $employee->notes,
            $this->mergeWhen($sensitive, fn () => [
                'national_id' => $employee->national_id,
                'salary_type' => $employee->salary_type->value,
                'salary_type_label' => $employee->salary_type->label(),
                'basic_salary' => $employee->basic_salary,
                'bank_name' => $employee->bank_name,
                'bank_account_no' => $employee->bank_account_no,
            ]),
            'created_at' => $employee->created_at?->toIso8601String(),
            'updated_at' => $employee->updated_at?->toIso8601String(),
            'can' => $this->when($user !== null, fn () => [
                'edit' => $user->can('update', $employee),
                'delete' => $user->can('delete', $employee),
                'view_sensitive' => $sensitive,
                'assign_courses' => $user->can('assignCourses', $employee),
            ]),
        ];
    }

    /** Authorized photo URL, versioned so browsers refetch after a replacement. */
    public static function photoUrl(Employee $employee): ?string
    {
        if (blank($employee->photo_path)) {
            return null;
        }

        return route('api.v1.employees.photo.show', [
            'employee' => $employee->id,
            'v' => substr(sha1($employee->photo_path), 0, 12),
        ]);
    }
}
