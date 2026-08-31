<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §39's three plans -- viewable by any authenticated user (a
 * pricing/upgrade comparison isn't organization-scoped or a management
 * action).
 */
class PlanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $plans = Plan::with('featureLimits.feature')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return ApiResponse::success(PlanResource::collection($plans));
    }
}
