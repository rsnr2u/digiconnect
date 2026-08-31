<?php

namespace App\Services\Ai;

use App\Exceptions\Ai\AiQuotaExceededException;
use App\Models\AiUsage;
use App\Models\Organization;
use App\Services\Billing\FeatureService;
use Illuminate\Support\Facades\Date;

/**
 * spec §38 "AI Cost Control": "Never allow unlimited uncontrolled AI API
 * usage." One credit = one successfully completed AI generation call
 * (brief or draft) -- not a token count, since computing a real
 * dollar-token conversion needs verified per-model pricing this codebase
 * doesn't have yet (CLAUDE.md "no invented precision"; see the `cost`
 * column's own comment on the ai_runs migration). Usage is tracked per
 * calendar month and reset by simply starting a new `ai_usage` row for
 * the new period -- nothing to "reset".
 */
class AiUsageService
{
    public function __construct(private readonly FeatureService $features) {}

    /**
     * `organizations.ai_credit_limit` is a per-org manual override
     * (null = "use the plan's limit", set = an explicit exception to it)
     * -- not the primary source of truth since Phase 12's billing plans
     * exist. Before Phase 12 this column *was* the only limit (a
     * documented placeholder, see the `OrganizationController::store`
     * history) -- kept as an override rather than removed, since a real
     * support/sales exception (e.g. a customer negotiated extra credits)
     * is a genuine, real-world need a rigid plan table alone can't cover.
     */
    public function effectiveCreditLimit(Organization $organization): ?int
    {
        return $organization->ai_credit_limit ?? $this->features->limitFor($organization, 'ai_credits');
    }

    /**
     * Called before a brief/draft generation job is even dispatched --
     * the job never runs (and never reaches the intelligence service) if
     * the organization is already over quota.
     *
     * `$credits` lets a caller that's about to dispatch several
     * generation calls at once (e.g. running every active GEO monitored
     * query in one request, spec §21) check the whole batch up front --
     * an org with only 2 credits left can't dispatch 5 GEO runs and have
     * 3 of them silently fail mid-batch.
     *
     * @throws AiQuotaExceededException
     */
    public function checkQuota(Organization $organization, int $credits = 1): void
    {
        $limit = $this->effectiveCreditLimit($organization);

        if ($limit === null) {
            return;
        }

        $used = $this->currentPeriodUsage($organization)->credits_used;

        if ($used + $credits > $limit) {
            throw new AiQuotaExceededException(
                "This organization has used its full monthly AI credit allowance ({$used}/{$limit}). ".
                'Credits reset at the start of next month.'
            );
        }
    }

    /**
     * Only called on a *successful* generation (see GenerateContentBriefJob/
     * GenerateContentDraftJob) -- a failed or unavailable attempt never
     * reached (or never completed at) the LLM vendor, so it isn't charged.
     */
    public function recordUsage(Organization $organization, int $credits = 1): AiUsage
    {
        $usage = $this->currentPeriodUsage($organization);
        $usage->increment('credits_used', $credits);

        return $usage->fresh();
    }

    public function currentPeriodUsage(Organization $organization): AiUsage
    {
        return AiUsage::firstOrCreate(
            ['organization_id' => $organization->id, 'period' => Date::now()->format('Y-m')],
            ['credits_used' => 0],
        );
    }
}
