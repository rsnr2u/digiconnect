<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\ApiResponse;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    public function store(LoginRequest $request, AuditLogService $auditLog): JsonResponse
    {
        $throttleKey = Str::transliterate(Str::lower($request->input('email')).'|'.$request->ip());

        // Brute-force guard (spec §35), independent of the general API
        // rate limiter -- keyed by email+IP so it can't be used to lock
        // another account out by spamming their email from one IP.
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $credentials = $request->only('email', 'password');

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::user();

        $auditLog->record(
            'auth.login',
            actor: $user,
            organization: $user->currentOrganization,
            ip: $request->ip(),
        );

        return ApiResponse::success(new UserResource($user));
    }

    public function destroy(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ApiResponse::success(['message' => 'Logged out.']);
    }

    /**
     * Sign this user out on every other device/browser (spec §5 "Session
     * management"), keeping the current session active. Requires the
     * current password to confirm intent -- this is a real security
     * action, not a casual button press.
     */
    public function destroyOthers(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $guard->logoutOtherDevices($request->string('password')->value());

        return ApiResponse::success(['message' => 'Logged out of all other sessions.']);
    }
}
