<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AssignRequestIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_response_carries_a_request_id_header(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    public function test_an_incoming_request_id_is_echoed_back_instead_of_replaced(): void
    {
        $response = $this->withHeader('X-Request-Id', 'trace-abc-123')->getJson('/api/v1/health');

        $response->assertHeader('X-Request-Id', 'trace-abc-123');
    }

    public function test_two_requests_get_two_different_ids_when_none_is_supplied(): void
    {
        $first = $this->getJson('/api/v1/health')->headers->get('X-Request-Id');
        $second = $this->getJson('/api/v1/health')->headers->get('X-Request-Id');

        $this->assertNotSame($first, $second);
    }

    /**
     * Confirms the ordering choice in bootstrap/app.php actually works --
     * $request->user() must already be resolvable by the time
     * AssignRequestId runs, for an authenticated request's logs to carry
     * the real user_id/organization_id (spec §37).
     */
    public function test_an_authenticated_requests_log_context_carries_the_real_user_and_organization(): void
    {
        Log::spy();
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/auth/user')->assertOk();

        Log::shouldHaveReceived('withContext')->withArgs(function (array $context) use ($user) {
            return ($context['user_id'] ?? null) === $user->id
                && array_key_exists('organization_id', $context)
                && array_key_exists('request_id', $context);
        })->atLeast()->once();
    }
}
