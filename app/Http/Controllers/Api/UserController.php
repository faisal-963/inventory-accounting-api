<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/** User administration (permission: users.manage). */
class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::with('roles')->orderBy('name')->get());
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::create($request->safe()->only(['name', 'email', 'password']));
            $user->roles()->sync($this->roleIds($request->validated('roles')));

            return $user;
        });

        return (new UserResource($user->load('roles')))->response()->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        DB::transaction(function () use ($request, $user) {
            $user->update($request->safe()->only(['name', 'password', 'is_active']));

            if ($request->has('roles')) {
                $user->roles()->sync($this->roleIds($request->validated('roles')));
            }

            // A deactivated user, or one whose password was reset by an admin, is signed out everywhere.
            if (! $user->is_active || ($user->wasChanged('password') && $user->isNot($request->user()))) {
                $user->tokens()->delete();
            }
        });

        return new UserResource($user->refresh()->load('roles'));
    }

    /** The available roles and what each one grants. */
    public function roles(): JsonResponse
    {
        return response()->json([
            'data' => Role::with('permissions:id,name')->orderBy('id')->get()->map(fn (Role $role) => [
                'name' => $role->name,
                'label' => $role->label,
                'grants' => $role->permissions->pluck('name'),
            ]),
        ]);
    }

    private function roleIds(array $names): array
    {
        return Role::whereIn('name', $names)->pluck('id')->all();
    }
}
