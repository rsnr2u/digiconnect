<?php

namespace Tests\Feature;

use App\Enums\ContentDocumentStatus;
use App\Exceptions\Ai\AiGenerationFailedException;
use App\Jobs\GenerateContentDraftJob;
use App\Models\ContentBrief;
use App\Models\ContentDocument;
use App\Models\Website;
use App\Services\Ai\AiGatewayClient;
use App\Services\Ai\AiUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GenerateContentDraftJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeDraftResult(): array
    {
        return [
            'draft' => [
                'title' => 'Web Design in Hyderabad',
                'slug' => 'web-design-in-hyderabad',
                'meta_title' => 'Web Design Hyderabad | Acme',
                'meta_description' => 'Acme builds fast websites.',
                'body_html' => '<h1>Web Design in Hyderabad</h1><p>Acme builds websites.</p>',
            ],
            'seo_check' => [
                'word_count' => 120,
                'primary_keyword_count' => 2,
                'primary_keyword_in_title' => false,
                'primary_keyword_in_h1' => false,
                'heading_counts' => ['h1' => 1, 'h2' => 0, 'h3' => 0],
                'score' => 55,
            ],
            'ai_run' => [
                'provider' => 'openai',
                'model' => 'gpt-4o-mini',
                'prompt_version' => 'content-draft-v1',
                'input_tokens' => 600,
                'output_tokens' => 500,
                'latency_ms' => 1500,
            ],
        ];
    }

    private function generatingDocument(): ContentDocument
    {
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com']);
        $brief = ContentBrief::factory()->for($website)->ready()->create();

        return ContentDocument::factory()->for($website)->create(['content_brief_id' => $brief->id]);
    }

    public function test_fills_in_the_document_from_a_successful_generation(): void
    {
        $document = $this->generatingDocument();
        Http::fake(['*/api/v1/content/draft' => Http::response($this->fakeDraftResult())]);

        (new GenerateContentDraftJob($document->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $fresh = $document->fresh();
        $this->assertSame(ContentDocumentStatus::Draft, $fresh->status);
        $this->assertSame('web-design-in-hyderabad', $fresh->slug);
        $this->assertSame(55, $fresh->seo_score);
        $this->assertNotNull($fresh->ai_run_id);
    }

    public function test_creates_the_first_content_version(): void
    {
        $document = $this->generatingDocument();
        Http::fake(['*/api/v1/content/draft' => Http::response($this->fakeDraftResult())]);

        (new GenerateContentDraftJob($document->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $this->assertSame(1, $document->versions()->count());
        $version = $document->versions()->first();
        $this->assertSame(1, $version->version);
        $this->assertNull($version->edited_by);
    }

    public function test_records_ai_usage_on_success(): void
    {
        $document = $this->generatingDocument();
        Http::fake(['*/api/v1/content/draft' => Http::response($this->fakeDraftResult())]);

        (new GenerateContentDraftJob($document->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $usage = app(AiUsageService::class)->currentPeriodUsage($document->website->organization);
        $this->assertSame(1, $usage->credits_used);
    }

    public function test_sends_the_approved_briefs_content_as_context(): void
    {
        $document = $this->generatingDocument();
        Http::fake(['*/api/v1/content/draft' => Http::response($this->fakeDraftResult())]);

        (new GenerateContentDraftJob($document->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        Http::assertSent(fn ($request) => str_contains($request->body(), 'web design hyderabad'));
    }

    public function test_marks_the_document_failed_when_ai_is_unavailable(): void
    {
        $document = $this->generatingDocument();
        Http::fake(['*/api/v1/content/draft' => Http::response(['detail' => 'No AI provider configured.'], 503)]);

        (new GenerateContentDraftJob($document->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $fresh = $document->fresh();
        $this->assertSame(ContentDocumentStatus::Failed, $fresh->status);
        $this->assertNotNull($fresh->error);
        $this->assertSame(0, $document->versions()->count());
    }

    public function test_does_nothing_when_the_brief_is_missing(): void
    {
        $website = Website::factory()->verified()->create();
        $document = ContentDocument::factory()->for($website)->create(['content_brief_id' => null]);
        Http::fake();

        (new GenerateContentDraftJob($document->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        Http::assertNothingSent();
    }

    public function test_failed_marks_the_document_failed_with_the_error_message(): void
    {
        $document = $this->generatingDocument();

        (new GenerateContentDraftJob($document->id))->failed(new AiGenerationFailedException('provider timeout'));

        $fresh = $document->fresh();
        $this->assertSame(ContentDocumentStatus::Failed, $fresh->status);
        $this->assertSame('provider timeout', $fresh->error);
    }
}
