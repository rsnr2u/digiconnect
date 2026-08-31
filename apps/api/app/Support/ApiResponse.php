<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * The single source of truth for the API's response envelope (spec §34).
 *
 * Every JSON endpoint should return one of these two shapes so frontend
 * clients (see apps/web/src/lib/api-client.ts) can handle success/error
 * uniformly instead of every controller inventing its own shape.
 */
class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function success(mixed $data = [], array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => (object) $meta,
        ], $status);
    }

    /**
     * @param  array<string, mixed>|null  $details
     */
    public static function error(string $code, string $message, ?array $details = null, int $status = 400): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => array_filter([
                'code' => $code,
                'message' => $message,
                'details' => $details,
            ], fn ($value) => $value !== null),
        ], $status);
    }
}
