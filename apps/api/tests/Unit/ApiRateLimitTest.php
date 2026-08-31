<?php

namespace Tests\Unit;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * spec §38/§39: the `api` rate limiter registered in
 * AppServiceProvider::boot() sizes an authenticated user's bucket to
 * their organization's real plan limit -- resolves and invokes the
 * actual registered closure rather than re-implementing the logic, so a
 * change to the real limiter is what this test exercises.
 */
class ApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function limitFor(User $user): Limit
    {
        $request = Request::create('/api/v1/health');
        $request->setUserResolver(fn () => $user);

        $limiter = RateLimiter::limiter('api');

        return $limiter($request);
    }

    public function test_a_starter_organization_gets_the_baseline_limit(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->members()->attach($user, ['role' => OrganizationRole::Owner]);

        $limit = $this->limitFor($user);

        $this->assertSame(300, $limit->maxAttempts);
    }

    public function test_a_growth_organization_gets_a_higher_limit(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->members()->attach($user, ['role' => OrganizationRole::Owner]);
        $growth = Plan::where('slug', 'growth')->firstOrFail();
        $organization->subscription()->update(['plan_id' => $growth->id]);

        $limit = $this->limitFor($user);

        $this->assertSame(600, $limit->maxAttempts);
    }

    public function test_an_unauthenticated_request_gets_the_anonymous_baseline(): void
    {
        $request = Request::create('/api/v1/health');
        $request->setUserResolver(fn () => null);

        $limit = RateLimiter::limiter('api')($request);

        $this->assertSame(60, $limit->maxAttempts);
    }
}
