<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CmsPublicationStatus;
use App\Enums\ContentDocumentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\StoreCmsPublicationRequest;
use App\Http\Resources\CmsPublicationResource;
use App\Jobs\PublishContentToCmsJob;
use App\Models\CmsConnection;
use App\Models\ContentDocument;
use App\Models\Website;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Triggers a push/publish (spec §25) for one content document -- the
 * actual work happens in `PublishContentToCmsJob`, this just validates
 * the preconditions a queued job can't cheaply reject with a helpful
 * error (a 422 here is much more useful to the user than a job that
 * silently fails a minute later).
 */
class CmsPublicationController extends Controller
{
    public function index(Request $request, Website $website, ContentDocument $contentDocument): JsonResponse
    {
        $this->authorize('view', $website);
        abort_if($contentDocument->website_id !== $website->id, 404);

        $publications = $contentDocument->cmsPublications()->latest('created_at')->get();

        return ApiResponse::success(CmsPublicationResource::collection($publications));
    }

    public function store(StoreCmsPublicationRequest $request, Website $website, ContentDocument $contentDocument): JsonResponse
    {
        abort_if($contentDocument->website_id !== $website->id, 404);

        if (! in_array($contentDocument->status, [ContentDocumentStatus::Approved, ContentDocumentStatus::Published], true)) {
            return ApiResponse::error(
                'DOCUMENT_NOT_APPROVED',
                'This document must be Approved (or already Published) before it can be pushed to a CMS.',
                status: 422,
            );
        }

        $connection = CmsConnection::find($request->validated('cms_connection_id'));

        if ($connection === null || $connection->website_id !== $website->id) {
            return ApiResponse::error('CMS_CONNECTION_NOT_FOUND', 'That CMS connection does not exist for this website.', status: 422);
        }

        $publication = $contentDocument->cmsPublications()->create([
            'website_id' => $website->id,
            'cms_connection_id' => $connection->id,
            'requested_by' => $request->user()->id,
            'action' => $request->validated('action'),
            'status' => CmsPublicationStatus::Pending,
        ]);

        PublishContentToCmsJob::dispatch($publication->id);

        return ApiResponse::success(new CmsPublicationResource($publication), status: 201);
    }
}
