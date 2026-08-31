<?php

namespace Tests\Feature;

use App\Enums\CrawlStatus;
use App\Enums\OrganizationRole;
use App\Jobs\AnalyzeWebsiteJob;
use App\Models\CrawlRun;
use App\Models\SeoScore;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebsiteAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private function managerFor(Website $website): User
    {
        $manager = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($manager, ['role' => OrganizationRole::Manager]);

        return $manager;
    }

    public function test_a_manager_can_trigger_analysis_after_a_completed_crawl(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);
        $crawlRun = CrawlRun::factory()->for($website)->for($manager, 'triggeredBy')->completed()->create();

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/analyze");

        $response->assertStatus(202);
        Queue::assertPushed(AnalyzeWebsiteJob::class, fn ($job) => $job->crawlRunId === $crawlRun->id);
    }

    public function test_cannot_trigger_analysis_without_a_completed_crawl(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/analyze");

        $this->assertApiValidationError($response, 'website');
        Queue::assertNotPushed(AnalyzeWebsiteJob::class);
    }

    public function test_cannot_trigger_analysis_while_the_latest_crawl_is_still_running(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);
        CrawlRun::factory()->for($website)->for($manager, 'triggeredBy')->create(['status' => CrawlStatus::Running]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/analyze");

        $this->assertApiValidationError($response, 'website');
    }

    public function test_a_viewer_cannot_trigger_analysis(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($viewer, ['role' => OrganizationRole::Viewer]);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/analyze");

        $response->assertForbidden();
    }

    public function test_show_returns_the_latest_score(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);
        $crawlRun = CrawlRun::factory()->for($website)->for($manager, 'triggeredBy')->completed()->create();
        SeoScore::factory()->for($website)->for($crawlRun, 'crawlRun')->create();

        $response = $this->actingAs($manager)->getJson("/api/v1/websites/{$website->id}/analysis");

        $response->assertOk()->assertJsonPath('data.score_version', '1.0');
    }

    public function test_show_returns_not_found_when_never_analyzed(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->getJson("/api/v1/websites/{$website->id}/analysis");

        $response->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_a_non_member_cannot_view_the_analysis(): void
    {
        $website = Website::factory()->verified()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/websites/{$website->id}/analysis");

        $response->assertForbidden();
    }
}
