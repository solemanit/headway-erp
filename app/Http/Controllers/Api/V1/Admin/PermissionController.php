<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Services\Admin\RoleService;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Role;

class PermissionController extends ApiController
{
    public function __construct(private readonly RoleService $roles) {}

    /** GET /permissions — the grouped module × action matrix for the role editor. */
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        return $this->success($this->roles->permissionMatrix());
    }
}
