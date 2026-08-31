<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * spec §37 "Observability": "Every important operation should have:
 * request_id, organization_id, website_id, user_id, ...". This is the
 * `request_id` half -- every log line emitted while handling this
 * request (including from a queued job dispatched synchronously via the
 * `sync` connection, and from every `Log::` call in every controller/
 * service, since `Log::withContext()` applies to the whole request
 * lifecycle) carries the same ID, so a support engineer can grep one
 * value across the whole log stream for one request. Accepts an
 * incoming `X-Request-Id` (e.g. from a reverse proxy) rather than always
 * minting a new one, so a trace started upstream stays the same ID
 * end-to-end.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->header('X-Request-Id') ?: (string) Str::uuid();

        Log::withContext([
            'request_id' => $requestId,
            'user_id' => $request->user()?->id,
            'organization_id' => $request->user()?->current_organization_id,
        ]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
