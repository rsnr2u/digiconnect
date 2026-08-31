<?php

namespace App\Jobs;

use App\Enums\AiRunStatus;
use App\Enums\ContentDocumentStatus;
use App\Exceptions\Ai\AiGenerationFailedException;
use App\Exceptions\Ai\AiUnavailableException;
use App\Models\AiPrompt;
use App\Models\AiRun;
use App\Models\ContentBrief;
use App\Models\ContentDocument;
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
 * Runs the Content Agent's draft-generation call (spec §14/§16) for one
 * already-created `content_documents` row (status=generating, created by
 * ContentDocumentController@store from an already-Ready content_brief).
 * Same shape/reasoning as GenerateContentBriefJob -- see that class's
 * docblock, not repeated here.
 */
class GenerateContentDraftJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;

    public $timeout = 180;

    public function __construct(public readonly string $contentDocumentId)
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
        $document = ContentDocument::with(['website.organization', 'brief'])->findOrFail($this->contentDocumentId);
        $website = $document->website;
        $organization = $website->organization;
        $brief = $document->brief;

        if ($document->status !== ContentDocumentStatus::Generating || $brief === null) {
            return;
        }

        $businessPayload = $this->businessPayload($website);
        $briefPayload = $this->briefPayload($brief);

        try {
            $result = $client->generateDraft($website->url, $businessPayload, $briefPayload, 'en');
        } catch (AiUnavailableException $e) {
            $this->finalizeUnavailable($document, $organization, $e->getMessage());

            return;
        }

        $aiRunMeta = $result['ai_run'];
        $promptId = AiPrompt::firstOrCreate(
            ['key' => 'content_draft', 'version' => $aiRunMeta['prompt_version']],
            ['agent_type' => 'content', 'description' => 'Content draft generation (spec §16).'],
        )->id;

        DB::transaction(function () use ($document, $organization, $website, $result, $aiRunMeta, $promptId): void {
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

            $draft = $result['draft'];
            $seoCheck = $result['seo_check'];

            $document->update([
                'ai_run_id' => $aiRun->id,
                'title' => $draft['title'],
                'slug' => $draft['slug'],
                'meta_title' => $draft['meta_title'],
                'meta_description' => $draft['meta_description'],
                'body' => $draft['body_html'],
                'seo_score' => $seoCheck['score'],
                'keyword_usage' => [
                    'primary_keyword_count' => $seoCheck['primary_keyword_count'],
                    'primary_keyword_in_title' => $seoCheck['primary_keyword_in_title'],
                    'primary_keyword_in_h1' => $seoCheck['primary_keyword_in_h1'],
                    'word_count' => $seoCheck['word_count'],
                ],
                'heading_analysis' => $seoCheck['heading_counts'],
                'model' => $aiRunMeta['model'],
                'prompt_version' => $aiRunMeta['prompt_version'],
                'status' => ContentDocumentStatus::Draft,
                'error' => null,
            ]);

            $document->versions()->create([
                'version' => 1,
                'title' => $draft['title'],
                'body' => $draft['body_html'],
                'meta_title' => $draft['meta_title'],
                'meta_description' => $draft['meta_description'],
                'edited_by' => null, // AI-generated, not a human edit
            ]);
        });

        $usage->recordUsage($organization);
    }

    public function failed(?Throwable $exception): void
    {
        $document = ContentDocument::with('website.organization')->find($this->contentDocumentId);

        if ($document === null || $document->status !== ContentDocumentStatus::Generating) {
            return;
        }

        $message = $exception instanceof AiGenerationFailedException
            ? $exception->getMessage()
            : 'Content draft generation failed unexpectedly.';

        $document->update(['status' => ContentDocumentStatus::Failed, 'error' => $message]);

        AiRun::create([
            'organization_id' => $document->website->organization_id,
            'website_id' => $document->website_id,
            'agent_type' => 'content',
            'status' => AiRunStatus::Failed,
            'error' => $message,
        ]);

        Log::warning('content_draft_generation_failed', ['content_document_id' => $this->contentDocumentId, 'error' => $message]);
    }

    private function finalizeUnavailable(ContentDocument $document, Organization $organization, string $message): void
    {
        $document->update(['status' => ContentDocumentStatus::Failed, 'error' => $message]);

        AiRun::create([
            'organization_id' => $organization->id,
            'website_id' => $document->website_id,
            'agent_type' => 'content',
            'status' => AiRunStatus::Unavailable,
            'error' => $message,
        ]);

        Log::info('content_draft_generation_unavailable', ['content_document_id' => $document->id]);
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

    /**
     * @return array<string, mixed>
     */
    private function briefPayload(ContentBrief $brief): array
    {
        return [
            'primary_keyword' => $brief->primary_keyword,
            'secondary_keywords' => $brief->secondary_keywords ?? [],
            'search_intent' => $brief->search_intent,
            'target_audience' => $brief->target_audience,
            'suggested_title' => $brief->suggested_title,
            'meta_title' => $brief->meta_title,
            'meta_description' => $brief->meta_description,
            'h1' => $brief->h1,
            'heading_structure' => $brief->heading_structure ?? [],
            'questions_to_answer' => $brief->questions_to_answer ?? [],
            'entities' => $brief->entities ?? [],
            'internal_links' => $brief->internal_links ?? [],
            'external_references' => $brief->external_references ?? [],
            'cta' => $brief->cta,
            'schema_recommendation' => $brief->schema_recommendation,
        ];
    }
}
