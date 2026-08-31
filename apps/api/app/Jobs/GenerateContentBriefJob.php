<?php

namespace App\Jobs;

use App\Enums\AiRunStatus;
use App\Enums\ContentBriefStatus;
use App\Exceptions\Ai\AiGenerationFailedException;
use App\Exceptions\Ai\AiUnavailableException;
use App\Models\AiPrompt;
use App\Models\AiRun;
use App\Models\ContentBrief;
use App\Models\Organization;
use App\Models\Website;
use App\Services\Ai\AiGatewayClient;
use App\Services\Ai\AiUsageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs the Content Agent's brief-generation call (spec §14/§15) for one
 * already-created `content_briefs` row (status=generating, created by
 * ContentBriefController@store with just the user-supplied
 * primary_keyword/secondary_keywords/instructions).
 *
 * Same background-job shape as CrawlWebsiteJob/AnalyzeWebsiteJob (spec
 * §31), with one deliberate difference: AiUnavailableException (no
 * provider configured -- an expected, instant, non-transient state) is
 * caught here and finalized immediately rather than retried, since
 * retrying wouldn't change the outcome and would only add latency the
 * user is actively waiting on (they triggered this from a form, not a
 * background chain). Only AiGenerationFailedException (a real,
 * potentially-transient failure) propagates for Laravel's normal retry.
 */
class GenerateContentBriefJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 120;

    public function __construct(public readonly string $contentBriefId)
    {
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
        $brief = ContentBrief::with('website.organization')->findOrFail($this->contentBriefId);
        $website = $brief->website;
        $organization = $website->organization;

        if ($brief->status !== ContentBriefStatus::Generating) {
            // Already finalized (e.g. a duplicate dispatch) -- nothing to do.
            return;
        }

        $businessPayload = $this->businessPayload($website);

        try {
            $result = $client->generateBrief(
                $website->url,
                $businessPayload,
                $brief->primary_keyword,
                $brief->secondary_keywords ?? [],
                $brief->additional_instructions,
                'en',
                $website->target_countries[0] ?? null,
            );
        } catch (AiUnavailableException $e) {
            $this->finalizeUnavailable($brief, $organization, $e->getMessage());

            return;
        }

        $aiRunMeta = $result['ai_run'];
        $promptId = AiPrompt::firstOrCreate(
            ['key' => 'content_brief', 'version' => $aiRunMeta['prompt_version']],
            ['agent_type' => 'content', 'description' => 'Content brief generation (spec §15).'],
        )->id;

        DB::transaction(function () use ($brief, $organization, $website, $result, $aiRunMeta, $promptId): void {
            $aiRun = AiRun::create([
                'organization_id' => $organization->id,
                'website_id' => $website->id,
                'ai_prompt_id' => $promptId,
                'agent_type' => 'content',
                'provider' => $aiRunMeta['provider'],
                'model' => $aiRunMeta['model'],
                'input_tokens' => $aiRunMeta['input_tokens'],
                'output_tokens' => $aiRunMeta['output_tokens'],
                'latency_ms' => $aiRunMeta['latency_ms'],
                'status' => AiRunStatus::Succeeded,
            ]);

            $b = $result['brief'];
            $brief->update([
                'ai_run_id' => $aiRun->id,
                'search_intent' => $b['search_intent'],
                'target_audience' => $b['target_audience'],
                'suggested_title' => $b['suggested_title'],
                'meta_title' => $b['meta_title'],
                'meta_description' => $b['meta_description'],
                'h1' => $b['h1'],
                'heading_structure' => $b['heading_structure'],
                'questions_to_answer' => $b['questions_to_answer'],
                'entities' => $b['entities'],
                'internal_links' => $b['internal_links'],
                'external_references' => $b['external_references'],
                'cta' => $b['cta'],
                'schema_recommendation' => $b['schema_recommendation'],
                'status' => ContentBriefStatus::Ready,
                'error' => null,
            ]);
        });

        $usage->recordUsage($organization);
    }

    public function failed(?Throwable $exception): void
    {
        $brief = ContentBrief::with('website.organization')->find($this->contentBriefId);

        if ($brief === null || $brief->status !== ContentBriefStatus::Generating) {
            return;
        }

        $message = $exception instanceof AiGenerationFailedException
            ? $exception->getMessage()
            : 'Content brief generation failed unexpectedly.';

        $brief->update(['status' => ContentBriefStatus::Failed, 'error' => $message]);

        AiRun::create([
            'organization_id' => $brief->website->organization_id,
            'website_id' => $brief->website_id,
            'agent_type' => 'content',
            'status' => AiRunStatus::Failed,
            'error' => $message,
        ]);

        Log::warning('content_brief_generation_failed', ['content_brief_id' => $this->contentBriefId, 'error' => $message]);
    }

    private function finalizeUnavailable(ContentBrief $brief, Organization $organization, string $message): void
    {
        $brief->update(['status' => ContentBriefStatus::Failed, 'error' => $message]);

        AiRun::create([
            'organization_id' => $organization->id,
            'website_id' => $brief->website_id,
            'agent_type' => 'content',
            'status' => AiRunStatus::Unavailable,
            'error' => $message,
        ]);

        Log::info('content_brief_generation_unavailable', ['content_brief_id' => $brief->id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function businessPayload(Website $website): array
    {
        return [
            'business_name' => $website->business_name,
            'industry' => $website->industry,
            'business_type' => $website->business_type,
            'business_description' => $website->business_description,
            'target_audience' => $website->target_audience,
            'target_countries' => $website->target_countries ?? [],
            'target_cities' => $website->target_cities ?? [],
            'target_languages' => $website->target_languages ?? [],
            'main_services' => $website->main_services ?? [],
            'brand_voice' => $website->brand_voice,
        ];
    }
}
