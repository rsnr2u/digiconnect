<?php

namespace Tests\Feature;

use App\Enums\ContentBriefStatus;
use App\Enums\ContentDocumentStatus;
use App\Enums\OrganizationRole;
use App\Jobs\GenerateContentBriefJob;
use App\Jobs\GenerateContentDraftJob;
use App\Models\ContentBrief;
use App\Models\ContentDocument;
use App\Models\Organization;
use App\Models\User;
use App\Models\Website;
use App\Services\Ai\AiUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebsiteContentTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_manager_can_request_a_content_brief(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $this->upgradeToGrowth($website->organization);
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/content-briefs", [
            'primary_keyword' => 'web design hyderabad',
            'secondary_keywords' => ['website development hyderabad'],
        ]);

        $response->assertCreated()->assertJsonPath('data.status', 'generating');
        $this->assertDatabaseHas('content_briefs', ['website_id' => $website->id, 'primary_keyword' => 'web design hyderabad']);
        Queue::assertPushed(GenerateContentBriefJob::class);
    }

    public function test_a_viewer_cannot_request_a_content_brief(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/content-briefs", [
            'primary_keyword' => 'web design hyderabad',
        ]);

        $response->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_requesting_a_brief_requires_a_primary_keyword(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/content-briefs", []);

        $this->assertApiValidationError($response, 'primary_keyword');
    }

    public function test_a_brief_request_is_rejected_once_the_organizations_ai_quota_is_used_up(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create(['ai_credit_limit' => 1]);
        $this->upgradeToGrowth($organization); // ai_content must be enabled to reach the quota check at all
        $website = Website::factory()->verified()->for($organization)->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        app(AiUsageService::class)->recordUsage($organization, 1);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/content-briefs", [
            'primary_keyword' => 'web design hyderabad',
        ]);

        $response->assertStatus(402)->assertJsonPath('error.code', 'AI_QUOTA_EXCEEDED');
        Queue::assertNothingPushed();
    }

    public function test_lists_content_briefs_for_a_website(): void
    {
        $website = Website::factory()->verified()->create();
        $member = $this->memberFor($website);
        ContentBrief::factory()->for($website)->ready()->create(['primary_keyword' => 'a']);

        $response = $this->actingAs($member)->getJson("/api/v1/websites/{$website->id}/content-briefs");

        $response->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_manager_can_request_a_draft_from_a_ready_brief(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $this->upgradeToGrowth($website->organization);
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $brief = ContentBrief::factory()->for($website)->ready()->create();

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/content-documents", [
            'content_brief_id' => $brief->id,
        ]);

        $response->assertCreated()->assertJsonPath('data.status', 'generating');
        Queue::assertPushed(GenerateContentDraftJob::class);
    }

    public function test_cannot_request_a_draft_from_a_brief_that_is_still_generating(): void
    {
        Queue::fake();
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $brief = ContentBrief::factory()->for($website)->create(['status' => ContentBriefStatus::Generating]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/content-documents", [
            'content_brief_id' => $brief->id,
        ]);

        $response->assertStatus(422);
        Queue::assertNothingPushed();
    }

    public function test_cannot_request_a_draft_from_a_brief_belonging_to_another_website(): void
    {
        Queue::fake();
        $websiteA = Website::factory()->verified()->create();
        $websiteB = Website::factory()->verified()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $briefOnB = ContentBrief::factory()->for($websiteB)->ready()->create();

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$websiteA->id}/content-documents", [
            'content_brief_id' => $briefOnB->id,
        ]);

        $this->assertApiValidationError($response, 'content_brief_id');
    }

    public function test_a_manager_can_save_an_edit_and_it_creates_a_new_version(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $document = ContentDocument::factory()->for($website)->draft()->create();
        $document->versions()->create(['version' => 1, 'title' => $document->title, 'body' => $document->body]);

        $response = $this->actingAs($manager)->putJson("/api/v1/websites/{$website->id}/content-documents/{$document->id}", [
            'title' => 'Edited Title',
            'body' => '<p>Edited body</p>',
        ]);

        $response->assertOk()->assertJsonPath('data.title', 'Edited Title');
        $this->assertSame(2, $document->versions()->count());
        $latest = $document->versions()->latest('version')->first();
        $this->assertSame($manager->id, $latest->edited_by);
    }

    public function test_a_document_can_move_from_draft_to_in_review(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $document = ContentDocument::factory()->for($website)->draft()->create();

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/content-documents/{$document->id}/status", [
            'status' => 'in_review',
        ]);

        $response->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->assertNotNull($document->fresh()->reviewed_at);
    }

    public function test_a_document_cannot_skip_straight_from_draft_to_published(): void
    {
        $website = Website::factory()->verified()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $document = ContentDocument::factory()->for($website)->draft()->create();

        $response = $this->actingAs($manager)->patchJson("/api/v1/websites/{$website->id}/content-documents/{$document->id}/status", [
            'status' => 'published',
        ]);

        $response->assertStatus(422);
        $this->assertSame(ContentDocumentStatus::Draft, $document->fresh()->status);
    }

    public function test_a_viewer_cannot_change_a_documents_status(): void
    {
        $website = Website::factory()->verified()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);
        $document = ContentDocument::factory()->for($website)->draft()->create();

        $response = $this->actingAs($viewer)->patchJson("/api/v1/websites/{$website->id}/content-documents/{$document->id}/status", [
            'status' => 'in_review',
        ]);

        $response->assertForbidden();
    }
}
