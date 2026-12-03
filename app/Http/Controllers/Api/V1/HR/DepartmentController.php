<?php

namespace App\Http\Controllers\Api\V1\HR;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\HR\IndexDepartmentsRequest;
use App\Http\Requests\Api\V1\HR\StoreDepartmentRequest;
use App\Http\Requests\Api\V1\HR\UpdateDepartmentRequest;
use App\Http\Resources\V1\HR\DepartmentResource;
use App\Models\Department;
use App\Services\HR\DepartmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartmentController extends ApiController
{
    public function __construct(private readonly DepartmentService $departments) {}

    /** GET /departments?search=&filter[is_active]=&sort=&per_page= */
    public function index(IndexDepartmentsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Department::class);

        $departments = $this->departments->paginate($request->string('search')->trim()->toString(), $this->perPage());

        return $this->paginated(DepartmentResource::collection($departments));
    }

    /** GET /departments/options?search= → [{id, label, name, code}] (active only, max 50) */
    public function options(Request $request): JsonResponse
    {
        $this->authorize('options', Department::class);

        $search = $request->string('search')->trim()->limit(100, '')->toString();

        return $this->success($this->departments->options($search)->map(fn (Department $department): array => [
            'id' => $department->id,
            'label' => $department->code !== null ? $department->name.' ('.$department->code.')' : $department->name,
            'name' => $department->name,
            'code' => $department->code,
        ])->values()->all());
    }

    /** POST /departments */
    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $this->authorize('create', Department::class);

        $department = $this->departments->create($request->departmentData());

        return $this->created(new DepartmentResource($department), 'Department created successfully.');
    }

    /** GET /departments/{department} */
    public function show(Department $department): JsonResponse
    {
        $this->authorize('view', $department);

        return $this->success(new DepartmentResource($department->loadCount(['employees', 'designations'])));
    }

    /** PUT|PATCH /departments/{department} */
    public function update(UpdateDepartmentRequest $request, Department $department): JsonResponse
    {
        $this->authorize('update', $department);

        $department = $this->departments->update($department, $request->departmentData());

        return $this->success(new DepartmentResource($department), 'Department updated successfully.');
    }

    /** DELETE /departments/{department} — 409 while employees belong to it. */
    public function destroy(Department $department): JsonResponse
    {
        $this->authorize('delete', $department);

        $this->departments->delete($department);

        return $this->message('Department deleted.');
    }
}
