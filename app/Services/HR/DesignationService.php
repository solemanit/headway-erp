<?php

namespace App\Services\HR;

use App\Exceptions\BusinessRuleException;
use App\Models\Designation;
use App\Models\Employee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Designations (designations.* permissions). A designation belongs to a
 * department and its name is unique within that department.
 */
class DesignationService
{
    /** @return LengthAwarePaginator<int, Designation> */
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        return QueryBuilder::for(Designation::query()->with('department:id,name,code')->withCount('employees'))
            ->allowedFilters(
                AllowedFilter::exact('department_id'),
                AllowedFilter::callback('is_active', function (Builder $query, mixed $value): void {
                    $query->where('is_active', filter_var($value, FILTER_VALIDATE_BOOLEAN));
                }),
            )
            ->allowedSorts('name', 'created_at', 'employees_count')
            ->defaultSort('name')
            ->search($search)
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Active designations for select boxes (max 50), optionally of one department.
     *
     * @return Collection<int, Designation>
     */
    public function options(?string $search, ?int $departmentId): Collection
    {
        return Designation::query()
            ->with('department:id,name')
            ->active()
            ->when($departmentId !== null, fn (Builder $query) => $query->where('department_id', $departmentId))
            ->search($search)
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'department_id']);
    }

    /** @param  array{department_id: int, name: string, description?: string|null, is_active?: bool|null}  $data */
    public function create(array $data): Designation
    {
        $designation = Designation::create([
            'department_id' => $data['department_id'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->withRelations($designation);
    }

    /**
     * Moving a designation to another department is refused (409) while
     * employees hold it, since their department would no longer match.
     *
     * @param  array<string, mixed>  $data  validated subset of department_id, name, description, is_active
     */
    public function update(Designation $designation, array $data): Designation
    {
        DB::transaction(function () use ($designation, $data): void {
            $locked = Designation::query()->whereKey($designation->getKey())->lockForUpdate()->firstOrFail();

            if (array_key_exists('department_id', $data) && (int) $data['department_id'] !== (int) $locked->department_id) {
                $employees = $this->employeeCount($locked);
                if ($employees > 0) {
                    throw new BusinessRuleException(
                        "This designation cannot be moved to another department because {$employees} employee(s) hold it.",
                        409,
                        ['department_id' => ["The designation is held by {$employees} employee(s)."]],
                        'designation_in_use',
                    );
                }
            }

            $designation->fill($data)->save();
        }, 3);

        return $this->withRelations($designation);
    }

    /** Soft-deletes the designation; refused (409) while employees hold it. */
    public function delete(Designation $designation): void
    {
        DB::transaction(function () use ($designation): void {
            $locked = Designation::query()->whereKey($designation->getKey())->lockForUpdate()->firstOrFail();

            $employees = $this->employeeCount($locked);
            if ($employees > 0) {
                throw new BusinessRuleException(
                    "This designation cannot be deleted because {$employees} employee(s) hold it. Reassign them or deactivate the designation instead.",
                    409,
                    [],
                    'designation_in_use',
                );
            }

            $locked->delete();
        }, 3);
    }

    private function employeeCount(Designation $designation): int
    {
        return Employee::query()->where('designation_id', $designation->getKey())->count();
    }

    private function withRelations(Designation $designation): Designation
    {
        return $designation->load('department:id,name,code')->loadCount('employees');
    }
}
