<?php

namespace Tests\Feature;

use App\Contracts\DnsResolverContract;
use App\Enums\CmsPublicationAction;
use App\Enums\CmsPublicationStatus;
use App\Enums\ContentDocumentStatus;
use App\Jobs\PublishContentToCmsJob;
use App\Models\CmsConnection;
use App\Models\CmsPublication;
use App\Models\ContentDocument;
use App\Models\Website;
use App\Services\Cms\CmsPublisherResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class PublishContentToCmsJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Every push goes through SafeUrlFetcher's SSRF host check --
        // bind the fake resolver (defaults to a public IP for any host
        // not listed) so these tests don't depend on real DNS, same
        // pattern as WebsiteVerificationTest.
        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver);
    }

    private function connectionAndDocument(): array
    {
        $website = Website::factory()->create();
        $connection = CmsConnection::factory()->connected()->for($website)->create(['site_url' => 'https://acme.com']);
        $document = ContentDocument::factory()->approved()->for($website)->create();

        return [$website, $connection, $document];
    }

    public function test_creates_a_new_post_on_first_push(): void
    {
        [, $connection, $document] = $this->connectionAndDocument();
        Http::fake(['*/wp-json/wp/v2/posts' => Http::response(['id' => 7, 'link' => 'https://acme.com/?p=7'], 201)]);

        $publication = CmsPublication::factory()->for($document)->create([
            'website_id' => $connection->website_id,
            'cms_connection_id' => $connection->id,
            'action' => CmsPublicationAction::Push,
        ]);

        (new PublishContentToCmsJob($publication->id))->handle(app(CmsPublisherResolver::class));

        $publication->refresh();
        $this->assertSame(CmsPublicationStatus::Succeeded, $publication->status);
        $this->assertSame('7', $publication->remote_post_id);
        $this->assertSame('https://acme.com/?p=7', $publication->remote_url);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://acme.com/wp-json/wp/v2/posts');
    }

    public function test_updates_the_existing_post_on_a_second_push_instead_of_creating_a_duplicate(): void
    {
        [, $connection, $document] = $this->connectionAndDocument();
        CmsPublication::factory()->succeeded()->for($document)->create([
            'website_id' => $connection->website_id,
            'cms_connection_id' => $connection->id,
            'remote_post_id' => '7',
        ]);
        Http::fake(['*/wp-json/wp/v2/posts/7' => Http::response(['id' => 7, 'link' => 'https://acme.com/?p=7'], 200)]);

        $publication = CmsPublication::factory()->for($document)->create([
            'website_id' => $connection->website_id,
            'cms_connection_id' => $connection->id,
        ]);

        (new PublishContentToCmsJob($publication->id))->handle(app(CmsPublisherResolver::class));

        $publication->refresh();
        $this->assertSame(CmsPublicationStatus::Succeeded, $publication->status);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://acme.com/wp-json/wp/v2/posts' && $request->method() === 'POST');
        Http::assertSent(fn ($request) => $request->url() === 'https://acme.com/wp-json/wp/v2/posts/7');
    }

    public function test_uploads_and_attaches_a_featured_image_when_the_document_has_one(): void
    {
        [, $connection, $document] = $this->connectionAndDocument();
        $document->update(['featured_image_url' => 'https://images.example.com/hero.jpg']);
        Http::fake([
            'https://images.example.com/hero.jpg' => Http::response('fake-image-bytes', 200, ['Content-Type' => 'image/jpeg']),
            '*/wp-json/wp/v2/media' => Http::response(['id' => 99, 'source_url' => 'https://acme.com/wp-content/uploads/hero.jpg'], 201),
            '*/wp-json/wp/v2/posts' => Http::response(['id' => 7, 'link' => 'https://acme.com/?p=7'], 201),
            '*/wp-json/wp/v2/posts/7' => Http::response(['id' => 7, 'link' => 'https://acme.com/?p=7'], 200),
        ]);

        $publication = CmsPublication::factory()->for($document)->create([
            'website_id' => $connection->website_id,
            'cms_connection_id' => $connection->id,
        ]);

        (new PublishContentToCmsJob($publication->id))->handle(app(CmsPublisherResolver::class));

        $publication->refresh();
        $this->assertSame(CmsPublicationStatus::Succeeded, $publication->status);
        $this->assertTrue($publication->featured_image_uploaded);
        Http::assertSent(fn ($request) => $request->url() === 'https://acme.com/wp-json/wp/v2/media');
        Http::assertSent(fn ($request) => $request->url() === 'https://acme.com/wp-json/wp/v2/posts/7'
            && ($request['featured_media'] ?? null) === 99);
    }

    public function test_publish_action_sets_the_posts_status_to_publish(): void
    {
        [, $connection, $document] = $this->connectionAndDocument();
        Http::fake(['*/wp-json/wp/v2/posts*' => Http::response(['id' => 7, 'link' => 'https://acme.com/?p=7'], 201)]);

        $publication = CmsPublication::factory()->for($document)->create([
            'website_id' => $connection->website_id,
            'cms_connection_id' => $connection->id,
            'action' => CmsPublicationAction::Publish,
        ]);

        (new PublishContentToCmsJob($publication->id))->handle(app(CmsPublisherResolver::class));

        $publication->refresh();
        $this->assertSame(CmsPublicationStatus::Succeeded, $publication->status);
        Http::assertSent(fn ($request) => $request->url() === 'https://acme.com/wp-json/wp/v2/posts/7'
            && ($request['status'] ?? null) === 'publish');
    }

    public function test_records_a_failure_when_the_cms_rejects_the_request(): void
    {
        [, $connection, $document] = $this->connectionAndDocument();
        Http::fake(['*/wp-json/wp/v2/posts' => Http::response(['code' => 'rest_cannot_create', 'message' => 'Sorry, you are not allowed to create posts.'], 401)]);

        $publication = CmsPublication::factory()->for($document)->create([
            'website_id' => $connection->website_id,
            'cms_connection_id' => $connection->id,
        ]);

        (new PublishContentToCmsJob($publication->id))->handle(app(CmsPublisherResolver::class));

        $publication->refresh();
        $this->assertSame(CmsPublicationStatus::Failed, $publication->status);
        $this->assertStringContainsString('not allowed to create posts', $publication->error);
    }

    public function test_refuses_to_push_a_document_that_is_no_longer_approved(): void
    {
        [, $connection, $document] = $this->connectionAndDocument();
        $document->update(['status' => ContentDocumentStatus::InReview]);
        Http::fake();

        $publication = CmsPublication::factory()->for($document)->create([
            'website_id' => $connection->website_id,
            'cms_connection_id' => $connection->id,
        ]);

        (new PublishContentToCmsJob($publication->id))->handle(app(CmsPublisherResolver::class));

        $publication->refresh();
        $this->assertSame(CmsPublicationStatus::Failed, $publication->status);
        Http::assertNothingSent();
    }

    public function test_refuses_to_push_to_a_site_url_that_resolves_to_a_private_address(): void
    {
        // Same SSRF protection every other user-supplied URL in this
        // project gets (spec §35) -- `site_url` is attacker-influenced
        // input like any other.
        $website = Website::factory()->create();
        $connection = CmsConnection::factory()->connected()->for($website)->create(['site_url' => 'http://internal-cms.test']);
        $document = ContentDocument::factory()->approved()->for($website)->create();
        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver(
            addressRecords: ['internal-cms.test' => ['127.0.0.1']],
        ));
        Http::fake();

        $publication = CmsPublication::factory()->for($document)->create([
            'website_id' => $website->id,
            'cms_connection_id' => $connection->id,
        ]);

        (new PublishContentToCmsJob($publication->id))->handle(app(CmsPublisherResolver::class));

        $publication->refresh();
        $this->assertSame(CmsPublicationStatus::Failed, $publication->status);
        Http::assertNothingSent();
    }
}
