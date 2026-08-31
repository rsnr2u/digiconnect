<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\Organization;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CLAUDE.md "audit trail on every write" -- Admin+ visibility, see OrganizationPolicy::viewAuditLogs. */
class AuditLogController extends Controller
{
    public function index(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('viewAuditLogs', $organization);

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $logs = $organization->auditLogs()->latest('created_at')->paginate($perPage);

        return ApiResponse::success(AuditLogResource::collection($logs->items()), [
            'current_page' => $logs->currentPage(),
            'last_page' => $logs->lastPage(),
            'total' => $logs->total(),
            'per_page' => $logs->perPage(),
        ]);
    }
}
