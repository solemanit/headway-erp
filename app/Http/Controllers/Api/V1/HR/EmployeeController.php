<?php

namespace App\Http\Controllers\Api\V1\HR;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\HR\EmployeeOptionsRequest;
use App\Http\Requests\Api\V1\HR\ExportEmployeesRequest;
use App\Http\Requests\Api\V1\HR\IndexEmployeesRequest;
use App\Http\Requests\Api\V1\HR\StoreEmployeeRequest;
use App\Http\Requests\Api\V1\HR\UpdateEmployeeRequest;
use App\Http\Resources\V1\HR\EmployeeOptionResource;
use App\Http\Resources\V1\HR\EmployeeResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\HR\EmployeeService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class EmployeeController extends ApiController
{
    public function __construct(private readonly EmployeeService $employees) {}

    /**
     * GET /employees?search=&filter[department_id|designation_id|employment_status|employment_type|is_instructor|date_from|date_to]=
     * &include=department,designation,user&sort=&per_page=
     */
    public function index(IndexEmployeesRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Employee::class);

        return $this->paginated(EmployeeResource::collection($this->employees->paginate($request->search(), $this->perPage())));
    }

    /** GET /employees/options?search=&instructors_only=1 → active employees (max 50) */
    public function options(EmployeeOptionsRequest $request): JsonResponse
    {
        $this->authorize('options', Employee::class);

        $options = $this->employees->options($request->search(), $request->instructorsOnly());

        return $this->success($options->toBase()->map(fn (Employee $employee) => new EmployeeOptionResource($employee)));
    }

    /** GET /employees/export?format=xlsx|pdf (+ list filters) */
    public function export(ExportEmployeesRequest $request): Response
    {
        $this->authorize('export', Employee::class);

        /** @var User $user */
        $user = $request->user();

        return $this->employees->export(
            $request->search(),
            $request->filters(),
            $request->exportFormat(),
            $user->can('viewSensitive', Employee::class),
        );
    }

    /** POST /employees (salary, bank and national ID values also need employees.edit) */
    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $this->authorize('create', Employee::class);
        if ($request->sendsSensitiveFields()) {
            $this->authorize('setSensitive', Employee::class);
        }

        $employee = $this->employees->create($request->employeeData());

        return $this->created(new EmployeeResource($employee), 'Employee created successfully.');
    }

    /** GET /employees/{employee} */
    public function show(Employee $employee): JsonResponse
    {
        $this->authorize('view', $employee);

        return $this->success(new EmployeeResource(
            $employee->load(['department:id,name,code', 'designation:id,name,department_id', 'user:id,name,email,status']),
        ));
    }

    /** PUT|PATCH /employees/{employee} */
    public function update(UpdateEmployeeRequest $request, Employee $employee): JsonResponse
    {
        $this->authorize('update', $employee);

        $employee = $this->employees->update($employee, $request->employeeData());

        return $this->success(new EmployeeResource($employee), 'Employee updated successfully.');
    }

    /** DELETE /employees/{employee} — 409 while they teach open batches or staff active courses. */
    public function destroy(Employee $employee): JsonResponse
    {
        $this->authorize('delete', $employee);

        $this->employees->delete($employee);

        return $this->message('Employee deleted.');
    }
}
