<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\UpdateTaskStatusRequest;
use App\Http\Resources\TaskResource;
use App\Models\Task;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * spec §30 "Task / Action System". Tasks are created by
 * `OpportunityController::convertToTask` -- there's no standalone
 * "create a task from scratch" endpoint yet, since spec §50's V1 DoD
 * item is specifically "convert opportunities into tasks", not a
 * general-purpose to-do list.
 */
class TaskController extends Controller
{
    public function index(Request $request, Website $website): JsonResponse
    {
        $this->authorize('view', $website);

        $query = $website->tasks()->latest('created_at');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);
        $tasks = $query->paginate($perPage);

        return ApiResponse::success(TaskResource::collection($tasks->items()), [
            'current_page' => $tasks->currentPage(),
            'last_page' => $tasks->lastPage(),
            'total' => $tasks->total(),
            'per_page' => $tasks->perPage(),
        ]);
    }

    /**
     * spec §30's status lifecycle, enforced server-side the same way
     * `ContentDocumentController::updateStatus` enforces its own
     * transition graph -- CLAUDE.md "display is not a gate".
     */
    public function updateStatus(UpdateTaskStatusRequest $request, Website $website, Task $task): JsonResponse
    {
        abort_if($task->website_id !== $website->id, 404);

        $newStatus = TaskStatus::from($request->validated('status'));
        $current = $task->status;

        if (! in_array($newStatus->value, $current->allowedTransitions(), true)) {
            return ApiResponse::error(
                'INVALID_STATUS_TRANSITION',
                "Cannot move a {$current->label()} task to {$newStatus->label()}.",
                status: 422,
            );
        }

        $task->update([
            'status' => $newStatus,
            'completed_at' => $newStatus === TaskStatus::Completed ? now() : $task->completed_at,
        ]);

        return ApiResponse::success(new TaskResource($task->fresh()));
    }
}
