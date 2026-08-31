<?php

namespace App\Services\Billing;

use App\Exceptions\Billing\PlanFeatureUnavailableException;
use App\Exceptions\Billing\PlanLimitExceededException;
use App\Models\FeatureLimit;
use App\Models\Organization;
use App\Models\Plan;

/**
 * spec §39: "Do not hard-code plan limits throughout the application."
 * This is the ONLY place in the codebase that reads `feature_limits` --
 * every gate (website count, team seats, AI credits, AI content, GEO,
 * competitor analysis, CMS integrations) asks this service, never
 * queries `feature_limits` directly or hardcodes a plan-specific number
 * itself.
 *
 * `keyword_tracking` is a real seeded feature row (every plan has it
 * enabled) but nothing calls `assertFeatureEnabled('keyword_tracking')`
 * -- there's no plan that lacks it, so there's nothing to gate; it
 * exists so a plan-comparison UI can list it honestly rather than this
 * service inventing "every plan has everything not explicitly limited."
 */
class FeatureService
{
    /**
     * The organization's current plan -- always resolvable in practice
     * (`Organization::booted()` provisions a real subscription for
     * every organization the moment it's created), but falls back to
     * Starter defensively rather than crashing if a subscription is
     * somehow missing (CLAUDE.md "a gate on your own paperwork never
     * blocks the customer's product").
     */
    public function plan(Organization $organization): Plan
    {
        return $organization->subscription?->plan
            ?? Plan::where('slug', 'starter')->firstOrFail();
    }

    /**
     * Null means unlimited. Returns 0 if the feature isn't defined for
     * the plan at all (fails closed on genuinely missing configuration,
     * rather than silently treating an undefined limit as unlimited).
     */
    public function limitFor(Organization $organization, string $featureKey): ?int
    {
        $limit = $this->limitRow($organization, $featureKey);

        if ($limit === null) {
            return 0;
        }

        return $limit->is_enabled ? $limit->limit_value : 0;
    }

    public function isEnabled(Organization $organization, string $featureKey): bool
    {
        return $this->limitRow($organization, $featureKey)?->is_enabled ?? false;
    }

    /**
     * @throws PlanFeatureUnavailableException
     */
    public function assertFeatureEnabled(Organization $organization, string $featureKey, string $featureLabel): void
    {
        if ($this->isEnabled($organization, $featureKey)) {
            return;
        }

        $plan = $this->plan($organization);

        throw new PlanFeatureUnavailableException(
            "{$featureLabel} isn't included in the {$plan->name} plan. Upgrade to use it."
        );
    }

    /**
     * @throws PlanLimitExceededException
     */
    public function assertWithinLimit(Organization $organization, string $featureKey, string $featureLabel, int $currentUsage, int $increment = 1): void
    {
        $limit = $this->limitFor($organization, $featureKey);

        if ($limit === null) {
            return;
        }

        if ($currentUsage + $increment > $limit) {
            $plan = $this->plan($organization);

            throw new PlanLimitExceededException(
                "This organization has reached its {$plan->name} plan limit for {$featureLabel} ({$currentUsage}/{$limit}). Upgrade to add more."
            );
        }
    }

    /** @throws PlanLimitExceededException */
    public function assertCanAddWebsite(Organization $organization): void
    {
        $this->assertWithinLimit($organization, 'websites', 'websites', $organization->websites()->count());
    }

    /** @throws PlanLimitExceededException */
    public function assertCanInviteMember(Organization $organization): void
    {
        $current = $organization->members()->count() + $organization->pendingInvitations()->count();
        $this->assertWithinLimit($organization, 'team_members', 'team members', $current);
    }

    private function limitRow(Organization $organization, string $featureKey): ?FeatureLimit
    {
        $plan = $this->plan($organization);

        return $plan->featureLimits()->whereHas('feature', fn ($q) => $q->where('key', $featureKey))->first();
    }
}
