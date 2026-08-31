<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_reports_ok_with_real_dependency_checks(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'status' => 'ok',
                    'service' => 'api',
                    'version' => 'v1',
                    'checks' => [
                        'database' => ['status' => 'ok'],
                        'redis' => ['status' => 'ok'],
                    ],
                ],
            ])
            ->assertJsonStructure([
                'success',
                'data' => ['status', 'service', 'version', 'timestamp', 'checks'],
                'meta',
            ]);
    }

    public function test_unknown_api_route_returns_the_standard_error_envelope(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $response->assertNotFound()
            ->assertJson([
                'success' => false,
                'error' => [
                    'code' => 'NOT_FOUND',
                ],
            ]);
    }
}
