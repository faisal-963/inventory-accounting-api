<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        // Same message for unknown email and wrong password, so the API does not reveal which emails exist.
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => [__('messages.auth.invalid_credentials')]]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => [__('messages.auth.deactivated')]]);
        }

        $minutes = config('sanctum.expiration');
        $token = $user->createToken(
            $credentials['device_name'] ?? 'api',
            ['*'],
            $minutes ? now()->addMinutes((int) $minutes) : null,
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ]);
    }

    /** The signed-in user with roles and effective permissions (wildcards expanded). */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles');

        return response()->json([
            'data' => (new UserResource($user))->resolve() + ['permissions' => $user->effectivePermissions()],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('messages.auth.logged_out')]);
    }
}
