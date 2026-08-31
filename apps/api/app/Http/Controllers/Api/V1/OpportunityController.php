<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\UpdateOpportunityStatusRequest;
use App\Http\Resources\OpportunityResource;
use App\Http\Resources\TaskResource;
use App\Models\Opportunity;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OpportunityController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $latestRun = $website->latestCrawlRun();

        if ($latestRun === null) {
            return ApiResponse::success([], ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => 0]);
        }

        $query = $latestRun->opportunities()->orderByRaw(
            "array_position(ARRAY['critical','high','medium','low'], priority)"
        );

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'ilike', "%{$search}%")->orWhere('description', 'ilike', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $opportunities = $query->paginate($perPage);

        return ApiResponse::success(OpportunityResource::collection($opportunities->items()), [
            'current_page' => $opportunities->currentPage(),
            'last_page' => $opportunities->lastPage(),
            'total' => $opportunities->total(),
            'per_page' => $opportunities->perPage(),
        ]);
    }

    public function update(UpdateOpportunityStatusRequest $request, Website $website, Opportunity $opportunity): JsonResponse
    {
        abort_if($opportunity->website_id !== $website->id, 404);

        $opportunity->update(['status' => $request->validated('status')]);

        return ApiResponse::success(new OpportunityResource($opportunity));
    }

    /**
     * spec §50 V1 DoD item 17 "Convert opportunities into tasks" -- the
     * task's `type` is inferred from the opportunity's own type
     * (`TaskType::forOpportunityType()`), title/description copied over
     * so the task stands on its own without needing to re-join the
     * opportunity. Same Manager+ threshold as changing an opportunity's
     * status.
     */
    public function convertToTask(Request $request, Website $website, Opportunity $opportunity): JsonResponse
    {
        $this->authorize('manageTasks', $website);
        abort_if($opportunity->website_id !== $website->id, 404);

        $task = $opportunity->tasks()->create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'type' => TaskType::forOpportunityType($opportunity->type),
            'title' => $opportunity->title,
            'description' => $opportunity->description,
            'status' => TaskStatus::Recommended,
            'created_by' => $request->user()->id,
        ]);

        return ApiResponse::success(new TaskResource($task), status: 201);
    }
}
