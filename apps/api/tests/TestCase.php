<?php

namespace Tests;

use App\Models\Organization;
use App\Models\Plan;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /**
     * Laravel's built-in assertJsonValidationErrors() expects the
     * framework's default {"errors": {...}} shape. This API nests
     * validation errors under error.details instead (spec §34's
     * envelope), so assert against that shape here in one place rather
     * than in every test.
     */
    protected function assertApiValidationError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath("error.details.{$field}.0", fn ($message) => is_string($message));
    }

    /**
     * Every organization auto-provisions on the free Starter plan
     * (`Organization::booted()`), which doesn't include AI content, GEO,
     * competitor analysis, or CMS integrations (spec §39). Tests for
     * those features (most of Phase 6-10's existing suite, written
     * before Phase 12's plan gating existed) move the organization onto
     * Growth first, same as a real customer would upgrade.
     */
    protected function upgradeToGrowth(Organization $organization): void
    {
        $growth = Plan::where('slug', 'growth')->firstOrFail();
        $organization->subscription()->update(['plan_id' => $growth->id]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Every real request to this API comes from the Next.js SPA, which
        // always sends an Origin header on cross-origin fetches -- that's
        // what Sanctum's EnsureFrontendRequestsAreStateful checks to decide
        // whether to start a session at all (config/sanctum.php's
        // `stateful` list). Without it, requests silently fall back to
        // stateless (no session), which breaks anything touching
        // $request->session() -- a gap found via a real failing test, not
        // assumed away.
        $this->withHeader('Origin', config('app.frontend_url'));
    }
}
