<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;

class PasswordResetLinkController extends Controller
{
    public function store(ForgotPasswordRequest $request): JsonResponse
    {
        Password::sendResetLink($request->only('email'));

        // Always the same response whether or not the email is
        // registered -- see ForgotPasswordRequest for why (no account
        // enumeration via this endpoint).
        return ApiResponse::success([
            'message' => 'If an account exists for that email, a password reset link has been sent.',
        ]);
    }
}
