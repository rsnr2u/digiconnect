<?php

namespace App\Services\Reporting;

use App\Enums\AiRunStatus;
use App\Enums\CmsPublicationStatus;
use App\Enums\ContentDocumentStatus;
use App\Enums\FindingCategory;
use App\Enums\FindingSeverity;
use App\Enums\InternalLinkStatus;
use App\Enums\OpportunityPriority;
use App\Enums\OpportunityStatus;
use App\Enums\OpportunityType;
use App\Models\CrawlRun;
use App\Models\Website;
use App\Services\Geo\GeoMetricsService;

/**
 * spec §26 "Reporting" -- a read-only aggregation layer over data every
 * earlier phase already computed and persisted (Growth Score/subscores
 * from Phase 5, opportunities from Phase 6, keyword tracking from
 * Phase 8, GEO metrics from Phase 9). No new analysis engine, no new
 * Python endpoint: "reporting" here means presenting existing state as a
 * cohesive report, not computing anything new (spec §41 "prefer simple
 * architecture over unnecessary abstraction").
 *
 * Findings/opportunities/internal-links are scoped to the website's
 * *latest* crawl run, the same convention `OpportunityController`/
 * `SeoFindingController` already use -- a report describes current
 * state, not accumulated history across every past crawl.
 *
 * PDF export and scheduled email reports (spec §26: "later") are
 * explicitly deferred by the spec's own wording, not an oversight here.
 */
class ReportingService
{
    /** spec §26/§28's "Website Overview". */
    public function overview(Website $website, GeoMetricsService $geoMetrics): array
    {
        $latestScore = $website->latestSeoScore();
        $latestRun = $website->latestCrawlRun();

        $byPriority = [];
        foreach (OpportunityPriority::cases() as $priority) {
            $byPriority[$priority->value] = $latestRun?->opportunities()
                ->where('status', OpportunityStatus::Open)
                ->where('priority', $priority)
                ->count() ?? 0;
        }

        $topOpportunities = $latestRun !== null
            ? $latestRun->opportunities()
                ->where('status', OpportunityStatus::Open)
                ->orderByRaw("array_position(ARRAY['critical','high','medium','low'], priority)")
                ->orderByRaw("array_position(ARRAY['high','medium','low'], impact)")
                ->limit(5)
                ->get(['id', 'type', 'title', 'priority', 'impact'])
                ->map(fn ($o) => [
                    'id' => $o->id,
                    'type' => $o->type,
                    'title' => $o->title,
                    'priority' => $o->priority,
                    'impact' => $o->impact,
                ])
            : [];

        $keywordsTracked = $website->keywords()->count();
        $keywordsWithRanking = $website->keywords()->whereHas('rankings')->count();
        $averageRank = $website->keywords()
            ->whereHas('rankings')
            ->get()
            ->map(fn ($k) => $k->latestRanking()?->rank)
            ->filter(fn ($rank) => $rank !== null);

        return [
            'growth_score' => $latestScore?->growth_score,
            'score_version' => $latestScore?->score_version,
            'subscores' => $latestScore?->subscores ?? [],
            'opportunities_by_priority' => $byPriority,
            'top_opportunities' => $topOpportunities,
            'keyword_visibility' => [
                'keywords_tracked' => $keywordsTracked,
                'keywords_with_ranking' => $keywordsWithRanking,
                'average_rank' => $averageRank->isNotEmpty() ? round($averageRank->avg(), 1) : null,
            ],
            // spec §28's "Organic clicks / Impressions / Average position"
            // are Google Search Console metrics -- Google integrations
            // (spec §24) aren't built yet, so these stay honestly
            // unavailable rather than fabricated (CLAUDE.md "never
            // fabricate SEO metrics").
            'organic_traffic' => [
                'available' => false,
                'reason' => 'Requires a Google Search Console connection (spec §24), which is not built yet.',
                'organic_clicks' => null,
                'impressions' => null,
                'average_position' => null,
            ],
            'geo_metrics' => $geoMetrics->compute($website),
            'recent_actions' => $this->recentActions($website, $latestRun),
        ];
    }

    /** spec §26 "SEO Report". */
    public function seo(Website $website): array
    {
        $latestRun = $website->latestCrawlRun();

        $findingsByCategory = [];
        foreach (FindingCategory::cases() as $category) {
            $bySeverity = ['total' => 0];
            foreach (FindingSeverity::cases() as $severity) {
                $bySeverity[$severity->value] = 0;
            }
            $findingsByCategory[$category->value] = $bySeverity;
        }

        if ($latestRun !== null) {
            $latestRun->findings()
                ->selectRaw('category, severity, count(*) as count')
                ->groupBy('category', 'severity')
                ->get()
                ->each(function ($row) use (&$findingsByCategory) {
                    $findingsByCategory[$row->category->value][$row->severity->value] = (int) $row->count;
                    $findingsByCategory[$row->category->value]['total'] += (int) $row->count;
                });
        }

        $internalLinks = ['total' => 0];
        foreach (InternalLinkStatus::cases() as $status) {
            $internalLinks[$status->value] = $latestRun?->internalLinkOpportunities()->where('status', $status)->count() ?? 0;
            $internalLinks['total'] += $internalLinks[$status->value];
        }

        $keywordGapOpportunities = $latestRun?->opportunities()->where('type', OpportunityType::KeywordGap)->count() ?? 0;

        $competitorGaps = ['total' => 0];
        foreach (OpportunityStatus::cases() as $status) {
            $competitorGaps[$status->value] = $latestRun?->opportunities()
                ->where('type', OpportunityType::CompetitorGap)
                ->where('status', $status)
                ->count() ?? 0;
            $competitorGaps['total'] += $competitorGaps[$status->value];
        }

        return [
            'crawl_run_id' => $latestRun?->id,
            'findings_by_category' => $findingsByCategory,
            'internal_links' => $internalLinks,
            'keyword_findings' => [
                'keywords_tracked' => $website->keywords()->count(),
                'keywords_without_ranking' => $website->keywords()->whereDoesntHave('rankings')->count(),
                'keyword_gap_opportunities' => $keywordGapOpportunities,
            ],
            'competitor_gaps' => [
                ...$competitorGaps,
                'competitors_analyzed' => $website->competitors()->whereNotNull('last_crawled_at')->count(),
            ],
        ];
    }

    /** spec §26 "AI Visibility Report" -- builds on Phase 9's GEO data. */
    public function aiVisibility(Website $website, GeoMetricsService $geoMetrics): array
    {
        $activeQueries = $website->geoQueries()->where('is_active', true)->with('runs.mentions', 'runs.citations')->get();
        $allRuns = $activeQueries->flatMap(fn ($q) => $q->runs->map(fn ($run) => [$q, $run]));
        $succeededRuns = $allRuns->filter(fn ($pair) => $pair[1]->status === AiRunStatus::Succeeded);

        $recentMentions = $succeededRuns
            ->sortByDesc(fn ($pair) => $pair[1]->created_at)
            ->take(10)
            ->map(fn ($pair) => [
                'query' => $pair[0]->query,
                'occurred_at' => $pair[1]->created_at,
                'mentioned' => $pair[1]->business_mentioned,
                'visibility_result' => $pair[1]->visibility_result,
            ])
            ->values();

        $citationsByDomain = [];
        $recentCitations = collect();
        foreach ($succeededRuns as [$query, $run]) {
            foreach ($run->citations as $citation) {
                $citationsByDomain[$citation->domain] = ($citationsByDomain[$citation->domain] ?? 0) + 1;
                $recentCitations->push([
                    'domain' => $citation->domain,
                    'url' => $citation->url,
                    'query' => $query->query,
                    'occurred_at' => $run->created_at,
                ]);
            }
        }
        $recentCitations = $recentCitations->sortByDesc('occurred_at')->take(10)->values();

        $visibilityTrend = $succeededRuns
            ->sortBy(fn ($pair) => $pair[1]->created_at)
            ->map(fn ($pair) => [
                'occurred_at' => $pair[1]->created_at,
                'query' => $pair[0]->query,
                'mentioned' => $pair[1]->business_mentioned,
                'visibility_result' => $pair[1]->visibility_result,
            ])
            ->values();

        $queryPerformance = $activeQueries->map(function ($query) {
            $runs = $query->runs->where('status', AiRunStatus::Succeeded);
            $mentionRate = $runs->isNotEmpty()
                ? round(($runs->where('business_mentioned', true)->count() / $runs->count()) * 100, 1)
                : null;

            return [
                'id' => $query->id,
                'query' => $query->query,
                'topic' => $query->topic,
                'runs_count' => $runs->count(),
                'mention_rate' => $mentionRate,
                'latest_visibility_result' => $query->latestRun()?->visibility_result,
            ];
        })->values();

        return [
            'metrics' => $geoMetrics->compute($website),
            'mentions' => [
                'total_runs' => $succeededRuns->count(),
                'total_mentioned' => $succeededRuns->filter(fn ($pair) => $pair[1]->business_mentioned)->count(),
                'recent' => $recentMentions,
            ],
            'citations' => [
                'total' => array_sum($citationsByDomain),
                'by_domain' => $citationsByDomain,
                'recent' => $recentCitations,
            ],
            'visibility_trend' => $visibilityTrend,
            'query_performance' => $queryPerformance,
        ];
    }

    /**
     * A merged, chronological feed of real, already-recorded state
     * changes (spec §28 "Recent Actions") -- computed on read from
     * existing timestamps rather than a new activity-log table, since
     * every underlying event already carries its own accurate timestamp
     * (CLAUDE.md "one source of truth": a separate log table would be a
     * second copy that could drift).
     */
    private function recentActions(Website $website, ?CrawlRun $latestRun): array
    {
        $actions = collect();

        $website->contentDocuments()
            ->where('status', ContentDocumentStatus::Published)
            ->whereNotNull('published_at')
            ->latest('published_at')
            ->limit(5)
            ->get(['id', 'title', 'published_at'])
            ->each(fn ($doc) => $actions->push([
                'type' => 'content_published',
                'label' => 'Published "'.($doc->title ?? 'Untitled').'"',
                'occurred_at' => $doc->published_at,
            ]));

        if ($latestRun !== null) {
            $latestRun->opportunities()
                ->where('status', OpportunityStatus::Resolved)
                ->latest('updated_at')
                ->limit(5)
                ->get(['id', 'title', 'updated_at'])
                ->each(fn ($o) => $actions->push([
                    'type' => 'opportunity_resolved',
                    'label' => 'Resolved: '.$o->title,
                    'occurred_at' => $o->updated_at,
                ]));

            $latestRun->internalLinkOpportunities()
                ->where('status', InternalLinkStatus::Accepted)
                ->latest('updated_at')
                ->limit(5)
                ->get(['id', 'anchor_text', 'updated_at'])
                ->each(fn ($link) => $actions->push([
                    'type' => 'internal_link_accepted',
                    'label' => 'Added internal link: "'.$link->anchor_text.'"',
                    'occurred_at' => $link->updated_at,
                ]));
        }

        $website->cmsPublications()
            ->where('status', CmsPublicationStatus::Succeeded)
            ->with('contentDocument:id,title')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->each(fn ($pub) => $actions->push([
                'type' => 'cms_published',
                'label' => 'Pushed "'.($pub->contentDocument?->title ?? 'Untitled').'" to WordPress',
                'occurred_at' => $pub->created_at,
            ]));

        return $actions->sortByDesc('occurred_at')->take(10)->values()->all();
    }
}
