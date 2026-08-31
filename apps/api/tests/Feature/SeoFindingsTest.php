<?php

namespace Tests\Feature;

use App\Enums\FindingCategory;
use App\Enums\FindingSeverity;
use App\Enums\OrganizationRole;
use App\Models\CrawlRun;
use App\Models\SeoFinding;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoFindingsTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => OrganizationRole::Viewer]);

        return $member;
    }

    public function test_lists_findings_from_the_latest_crawl_run(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $olderRun = CrawlRun::factory()->for($website)->completed()->create(['created_at' => now()->subDay()]);
        $latestRun = CrawlRun::factory()->for($website)->completed()->create();
        SeoFinding::factory()->for($website)->for($olderRun, 'crawlRun')->create(['issue' => 'Stale finding']);
        SeoFinding::factory()->for($website)->for($latestRun, 'crawlRun')->create(['issue' => 'Fresh finding']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/findings");

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.issue', 'Fresh finding');
    }

    public function test_orders_by_severity_critical_first(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        SeoFinding::factory()->for($website)->for($run, 'crawlRun')->create(['severity' => FindingSeverity::Low, 'issue' => 'low one']);
        SeoFinding::factory()->for($website)->for($run, 'crawlRun')->create(['severity' => FindingSeverity::Critical, 'issue' => 'critical one']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/findings");

        $response->assertOk()->assertJsonPath('data.0.issue', 'critical one');
    }

    public function test_filters_by_category(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        SeoFinding::factory()->for($website)->for($run, 'crawlRun')->create(['category' => FindingCategory::Technical, 'issue' => 'tech issue']);
        SeoFinding::factory()->for($website)->for($run, 'crawlRun')->create(['category' => FindingCategory::Content, 'issue' => 'content issue']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/findings?category=technical");

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.issue', 'tech issue');
    }

    public function test_searches_by_issue_text(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        SeoFinding::factory()->for($website)->for($run, 'crawlRun')->create(['issue' => 'Missing meta description.']);
        SeoFinding::factory()->for($website)->for($run, 'crawlRun')->create(['issue' => 'Missing H1 heading.']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/findings?search=h1");

        $response->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.issue', 'Missing H1 heading.');
    }

    public function test_returns_an_empty_list_when_no_crawl_has_run_yet(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/findings");

        $response->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_non_member_cannot_list_findings(): void
    {
        $website = Website::factory()->verified()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/websites/{$website->id}/findings");

        $response->assertForbidden();
    }
}
