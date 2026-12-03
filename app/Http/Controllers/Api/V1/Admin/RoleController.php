<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\StoreRoleRequest;
use App\Http\Requests\Api\V1\Admin\UpdateRolePermissionsRequest;
use App\Http\Requests\Api\V1\Admin\UpdateRoleRequest;
use App\Http\Resources\V1\Admin\RoleResource;
use App\Services\Admin\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class RoleController extends ApiController
{
    public function __construct(private readonly RoleService $roles) {}

    /** GET /roles?search=&sort=&per_page= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $search = $request->string('search')->limit(100, '')->toString();

        return $this->paginated(RoleResource::collection($this->roles->paginate($search, $this->perPage())));
    }

    /** POST /roles */
    public function store(StoreRoleRequest $request): JsonResponse
    {
        $this->authorize('create', Role::class);

        $role = $this->roles->create($request->string('name')->toString());

        return $this->created(new RoleResource($role), 'Role created successfully.');
    }

    /** GET /roles/{role} — includes permission names. */
    public function show(Role $role): JsonResponse
    {
        $this->authorize('view', $role);

        return $this->success(new RoleResource($this->roles->loadDetails($role)));
    }

    /** PUT /roles/{role} — rename. */
    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $this->authorize('update', $role);

        $role = $this->roles->rename($role, $request->string('name')->toString());

        return $this->success(new RoleResource($role), 'Role updated successfully.');
    }

    /** DELETE /roles/{role} */
    public function destroy(Role $role): JsonResponse
    {
        $this->authorize('delete', $role);

        $this->roles->delete($role);

        return $this->message('Role deleted.');
    }

    /** PUT /roles/{role}/permissions */
    public function updatePermissions(UpdateRolePermissionsRequest $request, Role $role): JsonResponse
    {
        $permissions = $request->permissions();
        $this->authorize('updatePermissions', [$role, $permissions]);

        $role = $this->roles->syncPermissions($role, $permissions);

        return $this->success(new RoleResource($role), 'Role permissions updated.');
    }
}
