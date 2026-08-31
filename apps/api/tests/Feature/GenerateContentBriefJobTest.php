<?php

namespace Tests\Feature;

use App\Enums\AiRunStatus;
use App\Enums\ContentBriefStatus;
use App\Exceptions\Ai\AiGenerationFailedException;
use App\Jobs\GenerateContentBriefJob;
use App\Models\ContentBrief;
use App\Models\Website;
use App\Services\Ai\AiGatewayClient;
use App\Services\Ai\AiUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GenerateContentBriefJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeBriefResult(): array
    {
        return [
            'brief' => [
                'search_intent' => 'commercial',
                'target_audience' => 'small business owners',
                'suggested_title' => 'Web Design in Hyderabad',
                'meta_title' => 'Web Design Hyderabad | Acme',
                'meta_description' => 'Acme builds fast websites.',
                'h1' => 'Web Design in Hyderabad',
                'heading_structure' => [['level' => 'h2', 'text' => 'Why Hire Us']],
                'questions_to_answer' => ['How much does it cost?'],
                'entities' => ['Hyderabad'],
                'internal_links' => ['/services'],
                'external_references' => [],
                'cta' => 'Get a quote',
                'schema_recommendation' => 'LocalBusiness',
            ],
            'ai_run' => [
                'provider' => 'openai',
                'model' => 'gpt-4o-mini',
                'prompt_version' => 'content-brief-v1',
                'input_tokens' => 400,
                'output_tokens' => 200,
                'latency_ms' => 900,
            ],
        ];
    }

    private function generatingBrief(): ContentBrief
    {
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com']);

        return ContentBrief::factory()->for($website)->create();
    }

    public function test_fills_in_the_brief_from_a_successful_generation(): void
    {
        $brief = $this->generatingBrief();
        Http::fake(['*/api/v1/content/brief' => Http::response($this->fakeBriefResult())]);

        (new GenerateContentBriefJob($brief->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $fresh = $brief->fresh();
        $this->assertSame(ContentBriefStatus::Ready, $fresh->status);
        $this->assertSame('Web Design in Hyderabad', $fresh->h1);
        $this->assertNotNull($fresh->ai_run_id);
        $this->assertSame(AiRunStatus::Succeeded, $fresh->aiRun->status);
    }

    public function test_records_ai_usage_on_success(): void
    {
        $brief = $this->generatingBrief();
        Http::fake(['*/api/v1/content/brief' => Http::response($this->fakeBriefResult())]);

        (new GenerateContentBriefJob($brief->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $usage = app(AiUsageService::class)->currentPeriodUsage($brief->website->organization);
        $this->assertSame(1, $usage->credits_used);
    }

    public function test_sends_the_websites_business_profile_as_context(): void
    {
        $brief = $this->generatingBrief();
        $brief->website->update(['business_name' => 'Acme Corp', 'industry' => 'Web Design']);
        Http::fake(['*/api/v1/content/brief' => Http::response($this->fakeBriefResult())]);

        (new GenerateContentBriefJob($brief->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        Http::assertSent(fn ($request) => str_contains($request->body(), 'Acme Corp'));
    }

    public function test_marks_the_brief_failed_when_ai_is_unavailable_without_charging_usage(): void
    {
        $brief = $this->generatingBrief();
        Http::fake(['*/api/v1/content/brief' => Http::response(['detail' => 'No AI provider configured.'], 503)]);

        (new GenerateContentBriefJob($brief->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $fresh = $brief->fresh();
        $this->assertSame(ContentBriefStatus::Failed, $fresh->status);
        $this->assertNotNull($fresh->error);

        $usage = app(AiUsageService::class)->currentPeriodUsage($brief->website->organization);
        $this->assertSame(0, $usage->credits_used);
    }

    public function test_handle_lets_a_generation_failure_propagate_so_the_queue_can_retry(): void
    {
        $brief = $this->generatingBrief();
        Http::fake(['*/api/v1/content/brief' => Http::response(['detail' => 'boom'], 502)]);

        $this->expectException(AiGenerationFailedException::class);

        (new GenerateContentBriefJob($brief->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));
    }

    public function test_failed_marks_the_brief_failed_with_the_error_message(): void
    {
        $brief = $this->generatingBrief();

        (new GenerateContentBriefJob($brief->id))->failed(new AiGenerationFailedException('provider timeout'));

        $fresh = $brief->fresh();
        $this->assertSame(ContentBriefStatus::Failed, $fresh->status);
        $this->assertSame('provider timeout', $fresh->error);
    }

    public function test_does_not_regenerate_an_already_finalized_brief(): void
    {
        $brief = $this->generatingBrief();
        $brief->update(['status' => ContentBriefStatus::Ready, 'h1' => 'Already done']);
        Http::fake();

        (new GenerateContentBriefJob($brief->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        Http::assertNothingSent();
        $this->assertSame('Already done', $brief->fresh()->h1);
    }
}
