<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\IndexUsersRequest;
use App\Http\Requests\Api\V1\Admin\ResetUserPasswordRequest;
use App\Http\Requests\Api\V1\Admin\StoreUserRequest;
use App\Http\Requests\Api\V1\Admin\UpdateUserRequest;
use App\Http\Requests\Api\V1\Admin\UpdateUserRolesRequest;
use App\Http\Resources\V1\Admin\UserOptionResource;
use App\Http\Resources\V1\Admin\UserResource;
use App\Models\User;
use App\Services\Admin\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends ApiController
{
    public function __construct(private readonly UserService $users) {}

    /** GET /users?search=&filter[status]=&filter[role]=&sort=&per_page= */
    public function index(IndexUsersRequest $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $users = $this->users->paginate($request->string('search')->trim()->toString(), $this->perPage());

        return $this->paginated(UserResource::collection($users));
    }

    /** GET /users/options?search= */
    public function options(Request $request): JsonResponse
    {
        $this->authorize('options', User::class);

        $search = $request->string('search')->limit(100, '')->toString();

        return $this->success(
            $this->users->options($search)->toBase()->map(fn (User $user) => new UserOptionResource($user)),
        );
    }

    /** POST /users */
    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $data = $request->userData();
        if ($data['roles'] !== []) {
            $this->authorize('assignRoles', [User::class, $data['roles']]);
        }

        $user = $this->users->create($data);

        return $this->created(new UserResource($user), 'User created successfully.');
    }

    /** GET /users/{user} */
    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return $this->success(new UserResource($user->load(['roles.permissions', 'permissions'])));
    }

    /** PUT /users/{user} */
    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $user = $this->users->update($user, $request->userData());

        return $this->success(new UserResource($user), 'User updated successfully.');
    }

    /** DELETE /users/{user} (soft delete) */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $this->users->delete($user, $this->actor($request));

        return $this->message('User deleted.');
    }

    /** POST /users/{user}/activate */
    public function activate(User $user): JsonResponse
    {
        $this->authorize('manage', $user);

        return $this->success(new UserResource($this->users->activate($user)), 'User activated.');
    }

    /** POST /users/{user}/deactivate — also revokes the user's tokens and sessions. */
    public function deactivate(Request $request, User $user): JsonResponse
    {
        $this->authorize('manage', $user);

        $user = $this->users->deactivate($user, $this->actor($request));

        return $this->success(new UserResource($user), 'User deactivated.');
    }

    /** PUT /users/{user}/roles */
    public function updateRoles(UpdateUserRolesRequest $request, User $user): JsonResponse
    {
        $roles = $request->roles();
        $this->authorize('assignRoles', [User::class, $roles, $user]);

        $user = $this->users->syncRoles($user, $roles, $this->actor($request));

        return $this->success(new UserResource($user), 'User roles updated.');
    }

    /** POST /users/{user}/reset-password — also signs the user out everywhere. */
    public function resetPassword(ResetUserPasswordRequest $request, User $user): JsonResponse
    {
        $this->authorize('manage', $user);

        $this->users->resetPassword($user, $request->string('password')->toString(), $this->actor($request));

        return $this->message('The password has been reset and the user has been signed out of all sessions.');
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
