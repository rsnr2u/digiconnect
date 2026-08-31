<?php

namespace App\Services\Ai;

use App\Exceptions\Ai\AiGenerationFailedException;
use App\Exceptions\Ai\AiUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for apps/intelligence's AI content-generation endpoints
 * (spec §15/§16). Same base URL/timeout config as
 * `App\Services\Intelligence\IntelligenceClient` -- it's the same running
 * service (spec §3's AI Gateway lives inside apps/intelligence, not as a
 * separate deployment) -- kept as its own class because its failure modes
 * are genuinely different: a 503 means "AI is off" (AiUnavailableException,
 * a graceful degrade a job should NOT retry), while everything else is a
 * real generation failure (AiGenerationFailedException, which the job
 * retries the normal way).
 */
class AiGatewayClient
{
    /**
     * @param  array<string, mixed>  $business  BusinessContext shape
     * @return array<string, mixed> the decoded GenerateBriefResponse JSON body
     */
    public function generateBrief(
        string $websiteUrl,
        array $business,
        string $primaryKeyword,
        array $secondaryKeywords,
        ?string $additionalInstructions,
        string $language,
        ?string $country,
    ): array {
        return $this->post('/api/v1/content/brief', [
            'website_url' => $websiteUrl,
            'business' => $business,
            'primary_keyword' => $primaryKeyword,
            'secondary_keywords' => $secondaryKeywords,
            'additional_instructions' => $additionalInstructions,
            'language' => $language,
            'country' => $country,
        ]);
    }

    /**
     * @param  array<string, mixed>  $business  BusinessContext shape
     * @param  array<string, mixed>  $brief  ContentBrief shape
     * @return array<string, mixed> the decoded GenerateDraftResponse JSON body
     */
    public function generateDraft(string $websiteUrl, array $business, array $brief, string $language): array
    {
        return $this->post('/api/v1/content/draft', [
            'website_url' => $websiteUrl,
            'business' => $business,
            'brief' => $brief,
            'language' => $language,
        ]);
    }

    /**
     * spec §21: asks the configured AI provider a monitored query for
     * real, via the same AI Gateway/queue/quota machinery as content
     * generation -- see docs/geo-aeo-engine.md.
     *
     * @param  array<string, mixed>  $business  GeoBusinessContext shape
     * @return array<string, mixed> the decoded RunGeoQueryResponse JSON body
     */
    public function runGeoQuery(string $websiteUrl, array $business, string $query): array
    {
        return $this->post('/api/v1/geo/query', [
            'website_url' => $websiteUrl,
            'business' => $business,
            'query' => $query,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws AiUnavailableException
     * @throws AiGenerationFailedException
     */
    private function post(string $path, array $payload): array
    {
        try {
            $response = Http::baseUrl(config('services.intelligence.url'))
                ->timeout(config('services.intelligence.timeout'))
                ->post($path, $payload);
        } catch (ConnectionException $e) {
            throw new AiGenerationFailedException("Could not reach the intelligence service for {$path}: {$e->getMessage()}", previous: $e);
        }

        if ($response->status() === 503) {
            throw new AiUnavailableException($response->json('detail') ?? 'AI is currently unavailable.');
        }

        if ($response->failed()) {
            throw new AiGenerationFailedException(
                "AI generation request to {$path} failed with HTTP {$response->status()}: {$response->body()}"
            );
        }

        return $response->json();
    }
}
