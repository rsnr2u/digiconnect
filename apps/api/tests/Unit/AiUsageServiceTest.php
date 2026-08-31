<?php

namespace Tests\Unit;

use App\Exceptions\Ai\AiQuotaExceededException;
use App\Models\Organization;
use App\Services\Ai\AiUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiUsageServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_quota_passes_when_under_the_limit(): void
    {
        $organization = Organization::factory()->create(['ai_credit_limit' => 5]);
        $service = app(AiUsageService::class);
        $service->recordUsage($organization, 2);

        $service->checkQuota($organization); // does not throw

        $this->addToAssertionCount(1);
    }

    public function test_check_quota_throws_once_the_limit_is_reached(): void
    {
        $organization = Organization::factory()->create(['ai_credit_limit' => 2]);
        $service = app(AiUsageService::class);
        $service->recordUsage($organization, 2);

        $this->expectException(AiQuotaExceededException::class);

        $service->checkQuota($organization);
    }

    /**
     * `ai_credit_limit` is a manual override (spec §39, Phase 12) -- null
     * doesn't mean unlimited, it means "use the organization's plan
     * limit" (every new organization starts on Starter, 50 credits).
     */
    public function test_check_quota_falls_back_to_the_organizations_plan_limit_when_no_override_is_set(): void
    {
        $organization = Organization::factory()->create(['ai_credit_limit' => null]);
        $service = app(AiUsageService::class);
        $service->recordUsage($organization, 50);

        $this->expectException(AiQuotaExceededException::class);

        $service->checkQuota($organization);
    }

    public function test_check_quota_never_throws_when_an_explicit_override_is_generous(): void
    {
        $organization = Organization::factory()->create(['ai_credit_limit' => 10000]);
        $service = app(AiUsageService::class);
        $service->recordUsage($organization, 1000);

        $service->checkQuota($organization); // does not throw

        $this->addToAssertionCount(1);
    }

    public function test_check_quota_accounts_for_a_multi_credit_batch(): void
    {
        $organization = Organization::factory()->create(['ai_credit_limit' => 5]);
        $service = app(AiUsageService::class);
        $service->recordUsage($organization, 3);

        // 3 used + 2 requested = 5, exactly at the limit -- allowed.
        $service->checkQuota($organization, credits: 2);
        $this->addToAssertionCount(1);

        // 3 used + 3 requested = 6, over the limit of 5 -- refused.
        $this->expectException(AiQuotaExceededException::class);
        $service->checkQuota($organization, credits: 3);
    }

    public function test_record_usage_accumulates_within_the_same_period(): void
    {
        $organization = Organization::factory()->create();
        $service = app(AiUsageService::class);

        $service->recordUsage($organization);
        $service->recordUsage($organization);
        $usage = $service->recordUsage($organization);

        $this->assertSame(3, $usage->credits_used);
    }

    public function test_usage_is_scoped_per_organization(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $service = app(AiUsageService::class);

        $service->recordUsage($orgA, 5);

        $this->assertSame(5, $service->currentPeriodUsage($orgA)->credits_used);
        $this->assertSame(0, $service->currentPeriodUsage($orgB)->credits_used);
    }
}
