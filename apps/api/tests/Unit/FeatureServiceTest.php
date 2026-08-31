<?php

namespace Tests\Unit;

use App\Exceptions\Billing\PlanFeatureUnavailableException;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Models\Organization;
use App\Models\Plan;
use App\Services\Billing\FeatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeatureServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_organization_is_on_the_starter_plan(): void
    {
        $organization = Organization::factory()->create();
        $service = app(FeatureService::class);

        $this->assertSame('starter', $service->plan($organization)->slug);
    }

    public function test_starter_does_not_include_ai_content(): void
    {
        $organization = Organization::factory()->create();
        $service = app(FeatureService::class);

        $this->assertFalse($service->isEnabled($organization, 'ai_content'));
    }

    public function test_growth_includes_ai_content_geo_competitor_analysis_and_integrations(): void
    {
        $organization = Organization::factory()->create();
        $this->upgradeToGrowth($organization);
        $service = app(FeatureService::class);

        $this->assertTrue($service->isEnabled($organization, 'ai_content'));
        $this->assertTrue($service->isEnabled($organization, 'geo'));
        $this->assertTrue($service->isEnabled($organization, 'competitor_analysis'));
        $this->assertTrue($service->isEnabled($organization, 'integrations'));
    }

    public function test_starter_websites_limit_is_one(): void
    {
        $organization = Organization::factory()->create();
        $service = app(FeatureService::class);

        $this->assertSame(1, $service->limitFor($organization, 'websites'));
    }

    public function test_agency_has_no_website_limit(): void
    {
        $organization = Organization::factory()->create();
        $agency = Plan::where('slug', 'agency')->firstOrFail();
        $organization->subscription()->update(['plan_id' => $agency->id]);
        $service = app(FeatureService::class);

        $this->assertNull($service->limitFor($organization, 'websites'));
    }

    public function test_assert_feature_enabled_throws_a_real_message_naming_the_current_plan(): void
    {
        $organization = Organization::factory()->create();
        $service = app(FeatureService::class);

        $this->expectException(PlanFeatureUnavailableException::class);
        $this->expectExceptionMessage("isn't included in the Starter plan");

        $service->assertFeatureEnabled($organization, 'ai_content', 'AI content generation');
    }

    public function test_assert_within_limit_throws_once_the_limit_would_be_exceeded(): void
    {
        $organization = Organization::factory()->create();
        $service = app(FeatureService::class);

        $this->expectException(PlanLimitExceededException::class);

        // Starter allows 1 website; already "at" 1 -> adding a 2nd throws.
        $service->assertWithinLimit($organization, 'websites', 'websites', currentUsage: 1);
    }

    public function test_assert_within_limit_passes_when_unlimited(): void
    {
        $organization = Organization::factory()->create();
        $agency = Plan::where('slug', 'agency')->firstOrFail();
        $organization->subscription()->update(['plan_id' => $agency->id]);
        $service = app(FeatureService::class);

        $service->assertWithinLimit($organization, 'websites', 'websites', currentUsage: 500);

        $this->addToAssertionCount(1);
    }

    public function test_an_undefined_feature_key_is_treated_as_disabled_not_unlimited(): void
    {
        $organization = Organization::factory()->create();
        $service = app(FeatureService::class);

        $this->assertFalse($service->isEnabled($organization, 'not_a_real_feature'));
        $this->assertSame(0, $service->limitFor($organization, 'not_a_real_feature'));
    }
}
