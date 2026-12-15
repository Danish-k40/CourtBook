<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('username', $request->validated('username'))->first();

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['username' => 'The provided credentials are incorrect.']);
        }

        return ApiResponse::success([
            'user' => UserResource::make($user),
            // Sanctum prefixes tokens with their database id ("12|…"). It also accepts the token without it, so drop the id.
            'token' => Str::after($user->createToken('api')->plainTextToken, '|'),
            'token_type' => 'Bearer',
        ], 'Logged in successfully.');
    }
}
