<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Reached by clicking the signed link in the verification email --
     * a real browser navigation, not a fetch call, so this redirects to
     * the frontend rather than returning JSON (spec §34's envelope is for
     * the JSON API surface; this endpoint is a one-off exception by
     * necessity).
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        $frontendUrl = rtrim(config('app.frontend_url'), '/');

        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->away("{$frontendUrl}/email-verified?status=already-verified");
        }

        // fulfill() marks the email verified and fires Verified itself
        // (see vendor/laravel/framework/.../EmailVerificationRequest) --
        // it returns void, so there's nothing to branch on here.
        $request->fulfill();

        return redirect()->away("{$frontendUrl}/email-verified?status=verified");
    }
}
