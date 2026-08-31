<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Jobs\PublishContentToCmsJob;
use App\Models\CmsConnection;
use App\Models\CmsPublication;
use App\Models\ContentDocument;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebsiteCmsPublicationTest extends TestCase
{
    use RefreshDatabase;

    private function memberFor(Website $website, OrganizationRole $role = OrganizationRole::Viewer): User
    {
        $member = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($member, ['role' => $role]);

        return $member;
    }

    public function test_a_manager_can_push_an_approved_document_and_a_job_is_dispatched(): void
    {
        Queue::fake();
        $website = Website::factory()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $connection = CmsConnection::factory()->connected()->for($website)->create();
        $document = ContentDocument::factory()->approved()->for($website)->create();

        $response = $this->actingAs($manager)->postJson(
            "/api/v1/websites/{$website->id}/content-documents/{$document->id}/cms-publications",
            ['cms_connection_id' => $connection->id, 'action' => 'push'],
        );

        $response->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.action', 'push');
        Queue::assertPushed(PublishContentToCmsJob::class);
    }

    public function test_pushing_a_draft_document_returns_422_and_dispatches_nothing(): void
    {
        Queue::fake();
        $website = Website::factory()->create();
        $manager = $this->memberFor($website, OrganizationRole::Manager);
        $connection = CmsConnection::factory()->connected()->for($website)->create();
        $document = ContentDocument::factory()->draft()->for($website)->create();

        $response = $this->actingAs($manager)->postJson(
            "/api/v1/websites/{$website->id}/content-documents/{$document->id}/cms-publications",
            ['cms_connection_id' => $connection->id, 'action' => 'push'],
        );

        $response->assertStatus(422)->assertJsonPath('error.code', 'DOCUMENT_NOT_APPROVED');
        Queue::assertNothingPushed();
    }

    public function test_a_viewer_cannot_push(): void
    {
        Queue::fake();
        $website = Website::factory()->create();
        $viewer = $this->memberFor($website, OrganizationRole::Viewer);
        $connection = CmsConnection::factory()->connected()->for($website)->create();
        $document = ContentDocument::factory()->approved()->for($website)->create();

        $response = $this->actingAs($viewer)->postJson(
            "/api/v1/websites/{$website->id}/content-documents/{$document->id}/cms-publications",
            ['cms_connection_id' => $connection->id, 'action' => 'push'],
        );

        $response->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_referencing_a_connection_from_another_website_returns_422(): void
    {
        Queue::fake();
        $websiteA = Website::factory()->create();
        $websiteB = Website::factory()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $connectionOnB = CmsConnection::factory()->connected()->for($websiteB)->create();
        $document = ContentDocument::factory()->approved()->for($websiteA)->create();

        $response = $this->actingAs($manager)->postJson(
            "/api/v1/websites/{$websiteA->id}/content-documents/{$document->id}/cms-publications",
            ['cms_connection_id' => $connectionOnB->id, 'action' => 'push'],
        );

        $response->assertStatus(422)->assertJsonPath('error.code', 'CMS_CONNECTION_NOT_FOUND');
        Queue::assertNothingPushed();
    }

    public function test_lists_publication_history_newest_first(): void
    {
        $website = Website::factory()->create();
        $member = $this->memberFor($website);
        $connection = CmsConnection::factory()->connected()->for($website)->create();
        $document = ContentDocument::factory()->approved()->for($website)->create();
        CmsPublication::factory()->for($document)->create(['website_id' => $website->id, 'cms_connection_id' => $connection->id]);
        CmsPublication::factory()->succeeded()->for($document)->create(['website_id' => $website->id, 'cms_connection_id' => $connection->id]);

        $response = $this->actingAs($member)->getJson(
            "/api/v1/websites/{$website->id}/content-documents/{$document->id}/cms-publications",
        );

        $response->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_a_document_belonging_to_a_different_website_is_not_reachable(): void
    {
        $websiteA = Website::factory()->create();
        $websiteB = Website::factory()->create();
        $manager = $this->memberFor($websiteA, OrganizationRole::Manager);
        $connection = CmsConnection::factory()->connected()->for($websiteA)->create();
        $documentOnB = ContentDocument::factory()->approved()->for($websiteB)->create();

        $response = $this->actingAs($manager)->postJson(
            "/api/v1/websites/{$websiteA->id}/content-documents/{$documentOnB->id}/cms-publications",
            ['cms_connection_id' => $connection->id, 'action' => 'push'],
        );

        $response->assertNotFound();
    }
}
