<?php

namespace App\Jobs;

use App\Enums\AiRunStatus;
use App\Exceptions\Ai\AiGenerationFailedException;
use App\Exceptions\Ai\AiUnavailableException;
use App\Models\AiRun;
use App\Models\Competitor;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use App\Models\Organization;
use App\Models\Website;
use App\Services\Ai\AiGatewayClient;
use App\Services\Ai\AiUsageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs the GEO Agent's monitored-query call (spec §14/§21) for one
 * `geo_queries` row -- asks the configured AI provider the query for
 * real via the same AI Gateway as content generation (spec §3), then
 * persists the deterministically-analyzed result as a `geo_runs` row
 * (plus `geo_mentions`/`geo_citations` child rows).
 *
 * Same background-job shape as GenerateContentBriefJob (spec §31):
 * `AiUnavailableException` (no provider configured) is caught and
 * finalized immediately as `unavailable`, never retried and never
 * charged (CLAUDE.md "AI is an accelerator, never load-bearing" /
 * spec §38 "a failed or unavailable attempt is never charged"). Only a
 * real `AiGenerationFailedException` propagates for Laravel's normal
 * retry.
 */
class RunGeoQueryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 120;

    public function __construct(public readonly string $geoQueryId)
    {
        // Same queue as content generation (spec §38 cost isolation) --
        // a GEO run is a real AI call, not a crawl/analysis.
        $this->queue = 'ai';
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [15];
    }

    public function handle(AiGatewayClient $client, AiUsageService $usage): void
    {
        $geoQuery = GeoQuery::with('website.organization')->findOrFail($this->geoQueryId);
        $website = $geoQuery->website;
        $organization = $website->organization;

        $business = $this->businessPayload($website);

        try {
            $result = $client->runGeoQuery($website->url, $business, $geoQuery->query);
        } catch (AiUnavailableException $e) {
            $this->finalizeUnavailable($geoQuery, $organization, $e->getMessage());

            return;
        }

        $aiRunMeta = $result['ai_run'];

        DB::transaction(function () use ($geoQuery, $website, $organization, $result, $aiRunMeta): void {
            $aiRun = AiRun::create([
                'organization_id' => $organization->id,
                'website_id' => $website->id,
                'agent_type' => 'geo_query',
                'provider' => $aiRunMeta['provider'],
                'model' => $aiRunMeta['model'],
                'input_tokens' => $aiRunMeta['input_tokens'],
                'output_tokens' => $aiRunMeta['output_tokens'],
                'latency_ms' => $aiRunMeta['latency_ms'],
                'status' => AiRunStatus::Succeeded,
            ]);

            $geoRun = GeoRun::create([
                'geo_query_id' => $geoQuery->id,
                'website_id' => $website->id,
                'ai_run_id' => $aiRun->id,
                'provider' => $aiRunMeta['provider'],
                'model' => $aiRunMeta['model'],
                'status' => AiRunStatus::Succeeded,
                'answer' => $result['answer'],
                'business_mentioned' => $result['business_mentioned'],
                'visibility_result' => $result['visibility_result'],
                'confidence' => $result['confidence'],
            ]);

            $competitorIdsByName = $website->competitors()->get()->keyBy(fn ($c) => mb_strtolower($c->name));

            foreach ($result['competitor_mentions'] ?? [] as $mention) {
                $geoRun->mentions()->create([
                    'competitor_id' => $competitorIdsByName->get(mb_strtolower($mention['name']))?->id,
                    'competitor_name' => $mention['name'],
                    'excerpt' => $mention['excerpt'] ?? null,
                ]);
            }

            foreach ($result['citations'] ?? [] as $citation) {
                $geoRun->citations()->create([
                    'domain' => $citation['domain'],
                    'url' => $citation['url'] ?? null,
                ]);
            }
        });

        $usage->recordUsage($organization);
    }

    public function failed(?Throwable $exception): void
    {
        $geoQuery = GeoQuery::with('website')->find($this->geoQueryId);

        if ($geoQuery === null) {
            return;
        }

        $message = $exception instanceof AiGenerationFailedException
            ? $exception->getMessage()
            : 'GEO query run failed unexpectedly.';

        GeoRun::create([
            'geo_query_id' => $geoQuery->id,
            'website_id' => $geoQuery->website_id,
            'provider' => 'unknown',
            'model' => 'unknown',
            'status' => AiRunStatus::Failed,
            'error' => $message,
        ]);

        Log::warning('geo_query_run_failed', ['geo_query_id' => $this->geoQueryId, 'error' => $message]);
    }

    private function finalizeUnavailable(GeoQuery $geoQuery, Organization $organization, string $message): void
    {
        GeoRun::create([
            'geo_query_id' => $geoQuery->id,
            'website_id' => $geoQuery->website_id,
            'provider' => 'none',
            'model' => 'none',
            'status' => AiRunStatus::Unavailable,
            'error' => $message,
        ]);

        AiRun::create([
            'organization_id' => $organization->id,
            'website_id' => $geoQuery->website_id,
            'agent_type' => 'geo_query',
            'status' => AiRunStatus::Unavailable,
            'error' => $message,
        ]);

        Log::info('geo_query_run_unavailable', ['geo_query_id' => $geoQuery->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function businessPayload(Website $website): array
    {
        /** @var Collection<int, Competitor> $competitors */
        $competitors = $website->competitors()->get();

        return [
            'business_name' => $website->business_name,
            'domain' => $website->domain,
            'competitors' => $competitors->map(fn (Competitor $c) => [
                'name' => $c->name,
                'domain' => $c->domain,
            ])->all(),
        ];
    }
}
