<?php

namespace Tests\Feature;

use App\Enums\CrawlStatus;
use App\Enums\OrganizationRole;
use App\Jobs\CrawlWebsiteJob;
use App\Models\CrawlRun;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebsiteCrawlTest extends TestCase
{
    use RefreshDatabase;

    private function managerFor(Website $website): User
    {
        $manager = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($manager, ['role' => OrganizationRole::Manager]);

        return $manager;
    }

    /**
     * These "start a crawl" tests dispatch behind Queue::fake() rather
     * than letting it actually run -- CrawlWebsiteJob's own behavior
     * (persisting pages, completing, failing) is covered directly against
     * the job in CrawlWebsiteJobTest, independent of which queue
     * connection happens to be active. The `sync` connection tests run
     * under (phpunit.xml) executes a dispatched job inline and re-throws
     * on failure -- exactly right for local dev visibility, but not
     * something an HTTP-layer test should couple itself to.
     */
    public function test_a_manager_can_start_a_crawl_for_a_verified_website(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/crawl");

        $response->assertCreated()->assertJsonPath('data.status', 'queued');
        $crawlRun = $website->crawlRuns()->first();
        $this->assertNotNull($crawlRun);
        $this->assertSame($manager->id, $crawlRun->triggered_by);
        Queue::assertPushed(CrawlWebsiteJob::class, fn ($job) => $job->crawlRunId === $crawlRun->id);
    }

    public function test_starting_a_crawl_uses_the_configured_defaults_when_no_options_are_given(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);

        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/crawl")->assertCreated();

        $crawlRun = $website->crawlRuns()->first();
        $this->assertSame(config('crawler.default_max_pages'), $crawlRun->max_pages);
        $this->assertSame(config('crawler.default_max_depth'), $crawlRun->max_depth);
    }

    public function test_starting_a_crawl_accepts_option_overrides(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);

        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/crawl", [
            'max_pages' => 10,
            'max_depth' => 1,
        ])->assertCreated();

        $crawlRun = $website->crawlRuns()->first();
        $this->assertSame(10, $crawlRun->max_pages);
        $this->assertSame(1, $crawlRun->max_depth);
    }

    public function test_a_viewer_cannot_start_a_crawl(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($viewer, ['role' => OrganizationRole::Viewer]);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/crawl");

        $response->assertForbidden();
    }

    public function test_a_crawl_cannot_start_for_an_unverified_website(): void
    {
        $website = Website::factory()->create(); // default status: created
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/crawl");

        $this->assertApiValidationError($response, 'website');
    }

    public function test_a_second_crawl_cannot_start_while_one_is_already_running(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);
        CrawlRun::factory()->for($website)->for($manager, 'triggeredBy')->create(['status' => CrawlStatus::Running]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/crawl");

        $this->assertApiValidationError($response, 'website');
    }

    public function test_crawl_options_are_validated(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/crawl", [
            'max_pages' => 100000,
        ]);

        $this->assertApiValidationError($response, 'max_pages');
    }

    public function test_show_returns_the_latest_crawl_run(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);
        CrawlRun::factory()->for($website)->for($manager, 'triggeredBy')->completed()->create();

        $response = $this->actingAs($manager)->getJson("/api/v1/websites/{$website->id}/crawl");

        $response->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_show_returns_not_found_when_no_crawl_has_run_yet(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->getJson("/api/v1/websites/{$website->id}/crawl");

        $response->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_a_non_member_cannot_view_crawl_status(): void
    {
        $website = Website::factory()->verified()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/websites/{$website->id}/crawl");

        $response->assertForbidden();
    }
}
