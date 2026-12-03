<?php

namespace App\Http\Controllers\Api\V1\HR;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\HR\DesignationOptionsRequest;
use App\Http\Requests\Api\V1\HR\IndexDesignationsRequest;
use App\Http\Requests\Api\V1\HR\StoreDesignationRequest;
use App\Http\Requests\Api\V1\HR\UpdateDesignationRequest;
use App\Http\Resources\V1\HR\DesignationResource;
use App\Models\Designation;
use App\Services\HR\DesignationService;
use Illuminate\Http\JsonResponse;

class DesignationController extends ApiController
{
    public function __construct(private readonly DesignationService $designations) {}

    /** GET /designations?search=&filter[department_id]=&filter[is_active]=&sort=&per_page= */
    public function index(IndexDesignationsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Designation::class);

        $designations = $this->designations->paginate($request->string('search')->trim()->toString(), $this->perPage());

        return $this->paginated(DesignationResource::collection($designations));
    }

    /** GET /designations/options?search=&department_id= → [{id, label, name, department_id, department_name}] */
    public function options(DesignationOptionsRequest $request): JsonResponse
    {
        $this->authorize('options', Designation::class);

        $options = $this->designations->options($request->search(), $request->departmentId());

        return $this->success($options->map(fn (Designation $designation): array => [
            'id' => $designation->id,
            'label' => $designation->name,
            'name' => $designation->name,
            'department_id' => $designation->department_id,
            'department_name' => $designation->department?->name,
        ])->values()->all());
    }

    /** POST /designations */
    public function store(StoreDesignationRequest $request): JsonResponse
    {
        $this->authorize('create', Designation::class);

        $designation = $this->designations->create($request->designationData());

        return $this->created(new DesignationResource($designation), 'Designation created successfully.');
    }

    /** GET /designations/{designation} */
    public function show(Designation $designation): JsonResponse
    {
        $this->authorize('view', $designation);

        return $this->success(new DesignationResource($designation->load('department:id,name,code')->loadCount('employees')));
    }

    /** PUT|PATCH /designations/{designation} */
    public function update(UpdateDesignationRequest $request, Designation $designation): JsonResponse
    {
        $this->authorize('update', $designation);

        $designation = $this->designations->update($designation, $request->designationData());

        return $this->success(new DesignationResource($designation), 'Designation updated successfully.');
    }

    /** DELETE /designations/{designation} — 409 while employees hold it. */
    public function destroy(Designation $designation): JsonResponse
    {
        $this->authorize('delete', $designation);

        $this->designations->delete($designation);

        return $this->message('Designation deleted.');
    }
}
