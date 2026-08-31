<?php

namespace App\Services\Geo;

use App\Enums\AiRunStatus;
use App\Models\Website;

/**
 * spec §21: "Calculate AI Visibility Score / Mention Rate / Citation
 * Rate / Competitor Share / Topic Visibility." Deterministic and
 * versioned (`METRICS_VERSION`), computed live from already-persisted
 * `geo_runs`/`geo_mentions`/`geo_citations` rows -- never another AI
 * call (CLAUDE.md "when automation can't answer deterministically, it
 * halts and flags -- it doesn't guess"; here it genuinely CAN answer
 * deterministically from real stored data, so it does).
 *
 * Lives in Laravel, not apps/intelligence, even though every other
 * "score" in this project (the DIGICONNECT Growth Score, spec §11) is
 * computed by the stateless Python service -- the historical `geo_runs`
 * data this needs only exists in Postgres, which apps/intelligence has
 * no access to (same "stateless Python, Laravel owns the schema" split
 * used everywhere else). See docs/geo-aeo-engine.md.
 *
 * "Current visibility" uses the latest successful run per active query
 * -- the same "latest reading, not full history" semantics as
 * `Keyword::latestRanking()` (docs/keyword-competitor-engine.md).
 */
class GeoMetricsService
{
    public const METRICS_VERSION = '1.0';

    /**
     * @return array<string, mixed>
     */
    public function compute(Website $website): array
    {
        $activeQueries = $website->geoQueries()->where('is_active', true)->with('runs.mentions', 'runs.citations')->get();
        $queriesTotal = $activeQueries->count();

        $latestSuccessfulRuns = $activeQueries
            ->map(fn ($query) => $query->runs
                ->where('status', AiRunStatus::Succeeded)
                ->sortByDesc('created_at')
                ->first())
            ->filter()
            ->values();

        $queriesRun = $latestSuccessfulRuns->count();

        if ($queriesRun === 0) {
            return [
                'metrics_version' => self::METRICS_VERSION,
                'queries_total' => $queriesTotal,
                'queries_run' => 0,
                'ai_visibility_score' => null,
                'mention_rate' => null,
                'citation_rate' => null,
                'competitor_share' => [],
                'topic_visibility' => [],
            ];
        }

        $mentionRate = $this->percentage(
            $latestSuccessfulRuns->where('business_mentioned', true)->count(),
            $queriesRun,
        );

        $normalizedDomain = mb_strtolower(preg_replace('/^www\./', '', $website->domain));
        $citedCount = $latestSuccessfulRuns->filter(
            fn ($run) => $run->citations->contains(fn ($citation) => $citation->domain === $normalizedDomain)
        )->count();
        $citationRate = $this->percentage($citedCount, $queriesRun);

        // Documented assumption (spec names the metric, not its exact
        // formula): weighted toward mentions since a direct mention is a
        // stronger visibility signal than merely being cited alongside
        // other sources.
        $aiVisibilityScore = round(($mentionRate * 0.6) + ($citationRate * 0.4), 1);

        $mentionCounts = [];
        foreach ($latestSuccessfulRuns as $run) {
            foreach ($run->mentions as $mention) {
                $mentionCounts[$mention->competitor_name] = ($mentionCounts[$mention->competitor_name] ?? 0) + 1;
            }
        }
        $competitorShare = [];
        foreach ($mentionCounts as $name => $count) {
            $competitorShare[$name] = $this->percentage($count, $queriesRun);
        }

        $topicVisibility = [];
        $queriesByTopic = $activeQueries->groupBy(fn ($query) => $query->topic ?: 'Uncategorized');
        foreach ($queriesByTopic as $topic => $topicQueries) {
            $topicQueryIds = $topicQueries->pluck('id');
            $topicRuns = $latestSuccessfulRuns->whereIn('geo_query_id', $topicQueryIds);

            if ($topicRuns->isEmpty()) {
                continue;
            }

            $topicVisibility[$topic] = $this->percentage($topicRuns->where('business_mentioned', true)->count(), $topicRuns->count());
        }

        return [
            'metrics_version' => self::METRICS_VERSION,
            'queries_total' => $queriesTotal,
            'queries_run' => $queriesRun,
            'ai_visibility_score' => $aiVisibilityScore,
            'mention_rate' => $mentionRate,
            'citation_rate' => $citationRate,
            'competitor_share' => $competitorShare,
            'topic_visibility' => $topicVisibility,
        ];
    }

    private function percentage(int $numerator, int $denominator): float
    {
        if ($denominator === 0) {
            return 0.0;
        }

        return round(($numerator / $denominator) * 100, 1);
    }
}
