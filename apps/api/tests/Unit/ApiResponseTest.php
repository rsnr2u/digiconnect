<?php

namespace Tests\Unit;

use App\Support\ApiResponse;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_success_matches_the_spec_envelope(): void
    {
        $response = ApiResponse::success(['id' => 1], ['page' => 1]);

        $payload = json_decode($response->getContent(), true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['success']);
        $this->assertSame(['id' => 1], $payload['data']);
        $this->assertSame(['page' => 1], $payload['meta']);
    }

    public function test_error_matches_the_spec_envelope_and_omits_null_details(): void
    {
        $response = ApiResponse::error('NOT_FOUND', 'Missing.', status: 404);

        $payload = json_decode($response->getContent(), true);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertFalse($payload['success']);
        $this->assertSame('NOT_FOUND', $payload['error']['code']);
        $this->assertSame('Missing.', $payload['error']['message']);
        $this->assertArrayNotHasKey('details', $payload['error']);
    }

    public function test_error_includes_details_when_given(): void
    {
        $response = ApiResponse::error('VALIDATION_ERROR', 'Invalid.', ['email' => ['Required.']], 422);

        $payload = json_decode($response->getContent(), true);

        $this->assertSame(['email' => ['Required.']], $payload['error']['details']);
    }
}
