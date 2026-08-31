<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class RegisterController extends Controller
{
    public function store(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        event(new Registered($user));

        // Registering signs the user in immediately (spec §2 step 1 flows
        // straight into step 2, "create a workspace") -- they still need
        // to verify their email, but that's enforced per-route via the
        // `verified` middleware on whatever needs it, not by blocking
        // login itself.
        Auth::login($user);

        $request->session()->regenerate();

        return ApiResponse::success(new UserResource($user), status: 201);
    }
}
