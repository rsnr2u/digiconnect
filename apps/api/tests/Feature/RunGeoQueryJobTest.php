<?php

namespace Tests\Feature;

use App\Enums\AiRunStatus;
use App\Enums\GeoVisibilityResult;
use App\Exceptions\Ai\AiGenerationFailedException;
use App\Jobs\RunGeoQueryJob;
use App\Models\Competitor;
use App\Models\GeoQuery;
use App\Models\Website;
use App\Services\Ai\AiGatewayClient;
use App\Services\Ai\AiUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RunGeoQueryJobTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGeoResult(array $overrides = []): array
    {
        return [...[
            'answer' => 'Acme is a great choice for web design in Hyderabad.',
            'business_mentioned' => true,
            'visibility_result' => 'mentioned',
            'confidence' => 1.0,
            'competitor_mentions' => [],
            'citations' => [],
            'ai_run' => [
                'provider' => 'openai',
                'model' => 'gpt-4o-mini',
                'prompt_version' => 'geo-query-v1',
                'input_tokens' => 50,
                'output_tokens' => 30,
                'latency_ms' => 500,
            ],
        ], ...$overrides];
    }

    private function activeQuery(): GeoQuery
    {
        $website = Website::factory()->verified()->create(['url' => 'https://acme.com']);

        return GeoQuery::factory()->for($website)->create();
    }

    public function test_persists_a_successful_run_with_a_provenance_ai_run(): void
    {
        $geoQuery = $this->activeQuery();
        Http::fake(['*/api/v1/geo/query' => Http::response($this->fakeGeoResult())]);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $run = $geoQuery->runs()->first();
        $this->assertSame(AiRunStatus::Succeeded, $run->status);
        $this->assertTrue($run->business_mentioned);
        $this->assertSame(GeoVisibilityResult::Mentioned, $run->visibility_result);
        $this->assertSame(1.0, $run->confidence);
        $this->assertNotNull($run->ai_run_id);
        $this->assertSame(AiRunStatus::Succeeded, $run->aiRun->status);
    }

    public function test_records_ai_usage_on_success(): void
    {
        $geoQuery = $this->activeQuery();
        Http::fake(['*/api/v1/geo/query' => Http::response($this->fakeGeoResult())]);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $usage = app(AiUsageService::class)->currentPeriodUsage($geoQuery->website->organization);
        $this->assertSame(1, $usage->credits_used);
    }

    public function test_persists_competitor_mentions_linked_to_an_existing_competitor(): void
    {
        $geoQuery = $this->activeQuery();
        $competitor = Competitor::factory()->for($geoQuery->website)->create(['name' => 'Widgetco']);
        Http::fake(['*/api/v1/geo/query' => Http::response($this->fakeGeoResult([
            'competitor_mentions' => [['name' => 'Widgetco', 'excerpt' => 'Widgetco is also popular']],
        ]))]);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $mention = $geoQuery->runs()->first()->mentions()->first();
        $this->assertSame('Widgetco', $mention->competitor_name);
        $this->assertSame($competitor->id, $mention->competitor_id);
    }

    public function test_persists_a_competitor_mention_even_when_no_matching_competitor_row_exists(): void
    {
        $geoQuery = $this->activeQuery();
        Http::fake(['*/api/v1/geo/query' => Http::response($this->fakeGeoResult([
            'competitor_mentions' => [['name' => 'SomeOtherCo', 'excerpt' => 'try SomeOtherCo']],
        ]))]);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $mention = $geoQuery->runs()->first()->mentions()->first();
        $this->assertSame('SomeOtherCo', $mention->competitor_name);
        $this->assertNull($mention->competitor_id);
    }

    public function test_persists_citations(): void
    {
        $geoQuery = $this->activeQuery();
        Http::fake(['*/api/v1/geo/query' => Http::response($this->fakeGeoResult([
            'citations' => [['domain' => 'widgetco.com', 'url' => 'https://widgetco.com/pricing']],
        ]))]);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $citation = $geoQuery->runs()->first()->citations()->first();
        $this->assertSame('widgetco.com', $citation->domain);
        $this->assertSame('https://widgetco.com/pricing', $citation->url);
    }

    public function test_sends_the_websites_own_declared_competitors_as_context(): void
    {
        $geoQuery = $this->activeQuery();
        Competitor::factory()->for($geoQuery->website)->create(['name' => 'Widgetco', 'domain' => 'widgetco.com']);
        Http::fake(['*/api/v1/geo/query' => Http::response($this->fakeGeoResult())]);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        Http::assertSent(fn ($request) => str_contains($request->body(), 'Widgetco') && str_contains($request->body(), 'widgetco.com'));
    }

    public function test_marks_the_run_unavailable_without_charging_usage_when_ai_is_unconfigured(): void
    {
        $geoQuery = $this->activeQuery();
        Http::fake(['*/api/v1/geo/query' => Http::response(['detail' => 'No AI provider configured.'], 503)]);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));

        $run = $geoQuery->runs()->first();
        $this->assertSame(AiRunStatus::Unavailable, $run->status);
        $this->assertNotNull($run->error);

        $usage = app(AiUsageService::class)->currentPeriodUsage($geoQuery->website->organization);
        $this->assertSame(0, $usage->credits_used);
    }

    public function test_handle_lets_a_generation_failure_propagate_so_the_queue_can_retry(): void
    {
        $geoQuery = $this->activeQuery();
        Http::fake(['*/api/v1/geo/query' => Http::response(['detail' => 'boom'], 502)]);

        $this->expectException(AiGenerationFailedException::class);

        (new RunGeoQueryJob($geoQuery->id))->handle(app(AiGatewayClient::class), app(AiUsageService::class));
    }

    public function test_failed_persists_a_failed_run_with_the_error_message(): void
    {
        $geoQuery = $this->activeQuery();

        (new RunGeoQueryJob($geoQuery->id))->failed(new AiGenerationFailedException('provider timeout'));

        $run = $geoQuery->runs()->first();
        $this->assertSame(AiRunStatus::Failed, $run->status);
        $this->assertSame('provider timeout', $run->error);
    }
}
