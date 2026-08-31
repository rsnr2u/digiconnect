<?php

namespace App\Services\Intelligence;

use App\Exceptions\AnalysisRequestFailedException;
use App\Exceptions\CompetitorGapReportRequestFailedException;
use App\Exceptions\CrawlRequestFailedException;
use App\Exceptions\InternalLinkDiscoveryRequestFailedException;
use App\Exceptions\OpportunityDiscoveryRequestFailedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for apps/intelligence's stateless crawl endpoint (spec §9).
 * Laravel owns the schema (crawl_runs/crawled_pages migrations) and
 * persistence; this only calls out and hands back the decoded JSON
 * response for `CrawlWebsiteJob` to map onto rows -- see
 * apps/intelligence/app/api/v1/crawl.py's docstring for the other half
 * of this "one source of truth" split.
 */
class IntelligenceClient
{
    /**
     * @return array<string, mixed> the decoded CrawlResult JSON body
     *
     * @throws CrawlRequestFailedException
     */
    public function crawl(string $startUrl, int $maxPages, int $maxDepth, float $crawlDelaySeconds): array
    {
        try {
            $response = Http::baseUrl(config('services.intelligence.url'))
                ->timeout(config('services.intelligence.timeout'))
                ->post('/api/v1/crawl', [
                    'start_url' => $startUrl,
                    'max_pages' => $maxPages,
                    'max_depth' => $maxDepth,
                    'crawl_delay_seconds' => $crawlDelaySeconds,
                ]);
        } catch (ConnectionException $e) {
            throw new CrawlRequestFailedException("Could not reach the intelligence service for {$startUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            throw new CrawlRequestFailedException(
                "Crawl request for {$startUrl} failed with HTTP {$response->status()}: {$response->body()}"
            );
        }

        return $response->json();
    }

    /**
     * @param  array<int, array<string, mixed>>  $pages  already-extracted
     *                                                   page data (CrawledPageResource shape), not raw HTML -- see
     *                                                   apps/intelligence/app/seo/schemas.py's PageInput.
     * @param  array<string, mixed>|null  $website  WebsiteLocalContext shape
     *                                              (business_type/address/phone/opening_hours/service_areas, spec §23) --
     *                                              feeds the "local_seo" score subscore (Phase 9). Omitted entirely
     *                                              when null so older/other callers don't need to pass an empty shape.
     * @return array<string, mixed> the decoded AnalyzeResponse JSON body
     *
     * @throws AnalysisRequestFailedException
     */
    public function analyze(string $websiteUrl, array $pages, ?array $website = null): array
    {
        try {
            $response = Http::baseUrl(config('services.intelligence.url'))
                ->timeout(config('services.intelligence.timeout'))
                ->post('/api/v1/analyze', [
                    'website_url' => $websiteUrl,
                    'pages' => $pages,
                    ...($website !== null ? ['website' => $website] : []),
                ]);
        } catch (ConnectionException $e) {
            throw new AnalysisRequestFailedException("Could not reach the intelligence service for {$websiteUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            throw new AnalysisRequestFailedException(
                "Analyze request for {$websiteUrl} failed with HTTP {$response->status()}: {$response->body()}"
            );
        }

        return $response->json();
    }

    /**
     * @param  array<string, mixed>  $website  WebsiteContext shape (business_type/industry/target_cities)
     * @param  array<int, array<string, mixed>>  $pages  PageSummaryInput shape
     * @param  array<int, array<string, mixed>>  $findings  FindingInput shape
     * @return array<string, mixed> the decoded DiscoverOpportunitiesResponse JSON body
     *
     * @throws OpportunityDiscoveryRequestFailedException
     */
    public function discoverOpportunities(string $websiteUrl, array $website, array $pages, array $findings): array
    {
        try {
            $response = Http::baseUrl(config('services.intelligence.url'))
                ->timeout(config('services.intelligence.timeout'))
                ->post('/api/v1/opportunities', [
                    'website_url' => $websiteUrl,
                    'website' => $website,
                    'pages' => $pages,
                    'findings' => $findings,
                ]);
        } catch (ConnectionException $e) {
            throw new OpportunityDiscoveryRequestFailedException("Could not reach the intelligence service for {$websiteUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            throw new OpportunityDiscoveryRequestFailedException(
                "Opportunity discovery request for {$websiteUrl} failed with HTTP {$response->status()}: {$response->body()}"
            );
        }

        return $response->json();
    }

    /**
     * @param  array<int, array<string, mixed>>  $pages  PageLinkInput shape
     * @return array<string, mixed> the decoded DiscoverInternalLinksResponse JSON body
     *
     * @throws InternalLinkDiscoveryRequestFailedException
     */
    public function discoverInternalLinks(string $websiteUrl, array $pages, int $maxSuggestionsPerPage = 5): array
    {
        try {
            $response = Http::baseUrl(config('services.intelligence.url'))
                ->timeout(config('services.intelligence.timeout'))
                ->post('/api/v1/internal-links', [
                    'website_url' => $websiteUrl,
                    'pages' => $pages,
                    'max_suggestions_per_page' => $maxSuggestionsPerPage,
                ]);
        } catch (ConnectionException $e) {
            throw new InternalLinkDiscoveryRequestFailedException("Could not reach the intelligence service for {$websiteUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            throw new InternalLinkDiscoveryRequestFailedException(
                "Internal link discovery request for {$websiteUrl} failed with HTTP {$response->status()}: {$response->body()}"
            );
        }

        return $response->json();
    }

    /**
     * @param  array<string, mixed>  $website  WebsiteContext shape (business_type/industry/target_cities/main_services)
     * @param  array<int, array<string, mixed>>  $websitePages  PageSummary shape
     * @param  array<int, array<string, mixed>>  $competitorPages  PageSummary shape
     * @return array<string, mixed> the decoded CompetitorGapResponse JSON body
     *
     * @throws CompetitorGapReportRequestFailedException
     */
    public function generateCompetitorGapReport(
        string $websiteUrl,
        array $website,
        array $websitePages,
        string $competitorName,
        string $competitorUrl,
        array $competitorPages,
    ): array {
        try {
            $response = Http::baseUrl(config('services.intelligence.url'))
                ->timeout(config('services.intelligence.timeout'))
                ->post('/api/v1/competitors/gap-report', [
                    'website_url' => $websiteUrl,
                    'website' => $website,
                    'website_pages' => $websitePages,
                    'competitor_name' => $competitorName,
                    'competitor_url' => $competitorUrl,
                    'competitor_pages' => $competitorPages,
                ]);
        } catch (ConnectionException $e) {
            throw new CompetitorGapReportRequestFailedException("Could not reach the intelligence service for {$websiteUrl}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            throw new CompetitorGapReportRequestFailedException(
                "Competitor gap report request for {$websiteUrl} failed with HTTP {$response->status()}: {$response->body()}"
            );
        }

        return $response->json();
    }
}
