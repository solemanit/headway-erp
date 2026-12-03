<?php

namespace App\Services\HR;

use App\Exceptions\BusinessRuleException;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Departments (departments.* permissions). CRUD is audited automatically by
 * the Auditable trait; a department referenced by employees cannot be deleted.
 */
class DepartmentService
{
    /** @return LengthAwarePaginator<int, Department> */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(Department::query()->withCount(['employees', 'designations']))
            ->allowedFilters(
                AllowedFilter::callback('is_active', function (Builder $query, mixed $value): void {
                    $query->where('is_active', filter_var($value, FILTER_VALIDATE_BOOLEAN));
                }),
            )
            ->allowedSorts('name', 'code', 'created_at', 'employees_count', 'designations_count')
            ->defaultSort('name')
            ->search($search)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Active departments for select boxes (max 50).
     *
     * @return Collection<int, Department>
     */
    public function options(?string $search): Collection
    {
        return Department::query()
            ->active()
            ->search($search)
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'code']);
    }

    /** @param  array{name: string, code?: string|null, description?: string|null, is_active?: bool|null}  $data */
    public function create(array $data): Department
    {
        $department = Department::create([
            'name' => $data['name'],
            'code' => $data['code'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->withCounts($department);
    }

    /** @param  array<string, mixed>  $data  validated subset of name, code, description, is_active */
    public function update(Department $department, array $data): Department
    {
        $department->fill($data)->save();

        return $this->withCounts($department);
    }

    /**
     * Soft-deletes the department together with its designations. Refused (409)
     * while employees belong to the department or to one of its designations.
     */
    public function delete(Department $department): void
    {
        DB::transaction(function () use ($department): void {
            $department = Department::query()->whereKey($department->getKey())->lockForUpdate()->firstOrFail();

            $designationIds = Designation::query()->where('department_id', $department->getKey())->pluck('id');

            $employees = Employee::query()
                ->where(fn (Builder $query) => $query
                    ->where('department_id', $department->getKey())
                    ->when($designationIds->isNotEmpty(), fn (Builder $q) => $q->orWhereIn('designation_id', $designationIds)))
                ->count();

            if ($employees > 0) {
                throw new BusinessRuleException(
                    "This department cannot be deleted because {$employees} employee(s) belong to it. Reassign them or deactivate the department instead.",
                    409,
                    [],
                    'department_in_use',
                );
            }

            Designation::query()->whereKey($designationIds)->get()->each(fn (Designation $designation) => $designation->delete());
            $department->delete();
        }, 3);
    }

    private function withCounts(Department $department): Department
    {
        return $department->loadCount(['employees', 'designations']);
    }
}
