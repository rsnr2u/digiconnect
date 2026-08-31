<?php

namespace Tests\Feature;

use App\Enums\ContentDocumentStatus;
use App\Enums\FindingCategory;
use App\Enums\FindingSeverity;
use App\Enums\InternalLinkStatus;
use App\Enums\OpportunityPriority;
use App\Enums\OpportunityStatus;
use App\Enums\OpportunityType;
use App\Enums\OrganizationRole;
use App\Models\CmsConnection;
use App\Models\CmsPublication;
use App\Models\ContentDocument;
use App\Models\CrawlRun;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use App\Models\InternalLinkOpportunity;
use App\Models\Keyword;
use App\Models\KeywordRanking;
use App\Models\Opportunity;
use App\Models\SeoFinding;
use App\Models\SeoScore;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteReportsTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    // ---- Website Overview ----

    public function test_overview_reports_growth_score_and_open_opportunities_by_priority(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        SeoScore::factory()->for($website)->for($run, 'crawlRun')->create(['growth_score' => 71.0]);
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['priority' => OpportunityPriority::Critical, 'status' => OpportunityStatus::Open]);
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['priority' => OpportunityPriority::Critical, 'status' => OpportunityStatus::Open]);
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['priority' => OpportunityPriority::High, 'status' => OpportunityStatus::Open]);
        // Resolved -- should not count toward the "open" rollup.
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['priority' => OpportunityPriority::Critical, 'status' => OpportunityStatus::Resolved]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/overview");

        $response->assertOk()
            ->assertJsonPath('data.growth_score', 71)
            ->assertJsonPath('data.opportunities_by_priority.critical', 2)
            ->assertJsonPath('data.opportunities_by_priority.high', 1)
            ->assertJsonPath('data.opportunities_by_priority.low', 0);
    }

    public function test_overview_marks_organic_traffic_unavailable_with_a_real_reason_instead_of_fabricating_it(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/overview");

        $response->assertOk()
            ->assertJsonPath('data.organic_traffic.available', false)
            ->assertJsonPath('data.organic_traffic.organic_clicks', null);
        $this->assertNotEmpty($response->json('data.organic_traffic.reason'));
    }

    public function test_overview_computes_keyword_visibility_from_real_rankings_only(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $ranked = Keyword::factory()->for($website)->create(['keyword' => 'web design hyderabad']);
        KeywordRanking::factory()->for($ranked, 'keyword')->create(['rank' => 4]);
        Keyword::factory()->for($website)->create(['keyword' => 'seo agency hyderabad']); // never ranked

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/overview");

        $response->assertOk()
            ->assertJsonPath('data.keyword_visibility.keywords_tracked', 2)
            ->assertJsonPath('data.keyword_visibility.keywords_with_ranking', 1)
            ->assertJsonPath('data.keyword_visibility.average_rank', 4);
    }

    public function test_overview_lists_recent_actions_from_real_state_changes_newest_first(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        ContentDocument::factory()->approved()->for($website)->create([
            'title' => 'Older post',
            'status' => ContentDocumentStatus::Published,
            'published_at' => now()->subDays(2),
        ]);
        ContentDocument::factory()->approved()->for($website)->create([
            'title' => 'Newer post',
            'status' => ContentDocumentStatus::Published,
            'published_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/overview");

        $response->assertOk();
        $labels = collect($response->json('data.recent_actions'))->pluck('label');
        $this->assertSame('Published "Newer post"', $labels->first());
        $this->assertTrue($labels->contains('Published "Older post"'));
    }

    public function test_a_non_member_cannot_view_the_overview_report(): void
    {
        $website = Website::factory()->verified()->create();
        $stranger = User::factory()->create();

        $response = $this->actingAs($stranger)->getJson("/api/v1/websites/{$website->id}/reports/overview");

        $response->assertForbidden();
    }

    // ---- SEO Report ----

    public function test_seo_report_groups_findings_by_category_and_severity_from_the_latest_crawl_only(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $olderRun = CrawlRun::factory()->for($website)->completed()->create(['created_at' => now()->subDay()]);
        $latestRun = CrawlRun::factory()->for($website)->completed()->create();
        SeoFinding::factory()->for($website)->for($olderRun, 'crawlRun')->create(['category' => FindingCategory::Technical, 'severity' => FindingSeverity::Critical]);
        SeoFinding::factory()->for($website)->for($latestRun, 'crawlRun')->create(['category' => FindingCategory::Technical, 'severity' => FindingSeverity::High]);
        SeoFinding::factory()->for($website)->for($latestRun, 'crawlRun')->create(['category' => FindingCategory::Technical, 'severity' => FindingSeverity::High]);
        SeoFinding::factory()->for($website)->for($latestRun, 'crawlRun')->create(['category' => FindingCategory::Content, 'severity' => FindingSeverity::Low]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/seo");

        $response->assertOk()
            ->assertJsonPath('data.findings_by_category.technical.high', 2)
            ->assertJsonPath('data.findings_by_category.technical.critical', 0)
            ->assertJsonPath('data.findings_by_category.technical.total', 2)
            ->assertJsonPath('data.findings_by_category.content.low', 1);
    }

    public function test_seo_report_counts_internal_links_and_competitor_gaps_by_status(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $run = CrawlRun::factory()->for($website)->completed()->create();
        InternalLinkOpportunity::factory()->for($website)->for($run, 'crawlRun')->create(['status' => InternalLinkStatus::Open]);
        InternalLinkOpportunity::factory()->for($website)->for($run, 'crawlRun')->create(['status' => InternalLinkStatus::Accepted]);
        Opportunity::factory()->for($website)->for($run, 'crawlRun')->create(['type' => OpportunityType::CompetitorGap, 'status' => OpportunityStatus::Open]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/seo");

        $response->assertOk()
            ->assertJsonPath('data.internal_links.open', 1)
            ->assertJsonPath('data.internal_links.accepted', 1)
            ->assertJsonPath('data.internal_links.total', 2)
            ->assertJsonPath('data.competitor_gaps.open', 1)
            ->assertJsonPath('data.competitor_gaps.total', 1);
    }

    public function test_seo_report_is_empty_but_not_an_error_when_no_crawl_has_run_yet(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/seo");

        $response->assertOk()->assertJsonPath('data.crawl_run_id', null)
            ->assertJsonPath('data.findings_by_category.technical.total', 0);
    }

    // ---- AI Visibility Report ----

    public function test_ai_visibility_report_summarizes_mentions_citations_and_query_performance(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $query = GeoQuery::factory()->for($website)->create(['query' => 'best web agency in Hyderabad', 'is_active' => true]);
        $run = GeoRun::factory()->create(['geo_query_id' => $query->id, 'website_id' => $website->id, 'business_mentioned' => true]);
        $run->citations()->create(['domain' => 'acme.com', 'url' => 'https://acme.com/']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/ai-visibility");

        $response->assertOk()
            ->assertJsonPath('data.mentions.total_runs', 1)
            ->assertJsonPath('data.mentions.total_mentioned', 1)
            ->assertJsonPath('data.citations.total', 1)
            ->assertJsonPath('data.query_performance.0.query', 'best web agency in Hyderabad')
            ->assertJsonPath('data.query_performance.0.mention_rate', 100)
            ->assertJsonCount(1, 'data.visibility_trend');
        $this->assertSame(1, $response->json('data.citations.by_domain')['acme.com']);
    }

    public function test_ai_visibility_report_is_empty_but_not_an_error_when_no_queries_exist(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/ai-visibility");

        $response->assertOk()
            ->assertJsonPath('data.mentions.total_runs', 0)
            ->assertJsonCount(0, 'data.query_performance');
    }

    public function test_recent_actions_include_a_successful_cms_push(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        $document = ContentDocument::factory()->approved()->for($website)->create(['title' => 'Pushed Post']);
        $connection = CmsConnection::factory()->connected()->for($website)->create();
        CmsPublication::factory()->succeeded()->for($document)->create([
            'website_id' => $website->id,
            'cms_connection_id' => $connection->id,
        ]);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/reports/overview");

        $labels = collect($response->json('data.recent_actions'))->pluck('label');
        $this->assertTrue($labels->contains('Pushed "Pushed Post" to WordPress'));
    }
}
