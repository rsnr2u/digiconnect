<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VerificationMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreWebsiteVerificationRequest;
use App\Http\Resources\WebsiteVerificationResource;
use App\Models\Website;
use App\Models\WebsiteVerification;
use App\Services\WebsiteVerification\WebsiteVerificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class WebsiteVerificationController extends Controller
{
    public function __construct(private readonly WebsiteVerificationService $verificationService) {}

    public function show(Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $verification = $website->verification;

        if ($verification === null) {
            return ApiResponse::error('NOT_FOUND', 'Verification has not been started for this website.', status: 404);
        }

        return $this->respondWithInstructions($website, $verification);
    }

    /**
     * Selects (or switches) the verification method and issues a fresh
     * token to check against.
     */
    public function store(StoreWebsiteVerificationRequest $request, Website $website): JsonResponse
    {
        $method = VerificationMethod::from($request->validated('method'));

        $verification = $this->verificationService->start($website, $request->user(), $method);

        return $this->respondWithInstructions($website, $verification, status: 201);
    }

    /**
     * Runs the check right now (spec §8). Rate-limited via routes/api.php
     * -- a verifier makes a real outbound DNS/HTTP call, so this can't be
     * left uncapped.
     */
    public function check(Website $website): JsonResponse
    {
        $this->authorize('manageVerification', $website);

        $verification = $website->verification;

        if ($verification === null) {
            return ApiResponse::error('NOT_FOUND', 'Verification has not been started for this website.', status: 404);
        }

        $verification = $this->verificationService->check($website, $verification);

        return $this->respondWithInstructions($website->refresh(), $verification);
    }

    private function respondWithInstructions(Website $website, WebsiteVerification $verification, int $status = 200): JsonResponse
    {
        $verification->instructions = $this->verificationService->instructions($website, $verification);

        return ApiResponse::success(new WebsiteVerificationResource($verification), status: $status);
    }
}
