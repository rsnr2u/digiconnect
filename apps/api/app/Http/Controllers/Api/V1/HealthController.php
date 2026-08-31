<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class HealthController extends Controller
{
    /**
     * Report service health, including real connectivity checks for the
     * database and Redis -- not just "the process is running" (spec §37/§41:
     * no fake implementations, even for something as small as a health
     * check).
     */
    public function __invoke(Request $request): JsonResponse
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
        ];

        $healthy = collect($checks)->every(fn (array $check) => $check['status'] === 'ok');

        $payload = [
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => 'api',
            'version' => config('app.api_version', 'v1'),
            'timestamp' => now()->toIso8601String(),
            'checks' => $checks,
        ];

        return ApiResponse::success($payload, status: $healthy ? 200 : 503);
    }

    /**
     * @return array{status: 'ok'|'error', message?: string}
     */
    private function checkDatabase(): array
    {
        try {
            DB::connection()->getPdo();

            return ['status' => 'ok'];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * @return array{status: 'ok'|'error', message?: string}
     */
    private function checkRedis(): array
    {
        try {
            Redis::connection()->ping();

            return ['status' => 'ok'];
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }
}
