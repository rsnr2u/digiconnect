<?php

namespace Tests\Feature;

use App\Contracts\DnsResolverContract;
use App\Enums\OrganizationRole;
use App\Enums\WebsiteStatus;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class WebsiteVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function managerFor(Website $website): User
    {
        $manager = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($manager, ['role' => OrganizationRole::Manager]);

        return $manager;
    }

    public function test_starting_verification_issues_a_token_and_instructions(): void
    {
        $website = Website::factory()->create(['domain' => 'verify-example.com', 'url' => 'https://verify-example.com']);
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", [
            'method' => 'meta_tag',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.method', 'meta_tag')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.instructions.method', 'meta_tag');
        $this->assertSame(WebsiteStatus::VerificationPending, $website->fresh()->status);
    }

    public function test_a_viewer_cannot_start_verification(): void
    {
        $website = Website::factory()->create();
        $viewer = User::factory()->create(['current_organization_id' => $website->organization_id]);
        $website->organization->members()->attach($viewer, ['role' => OrganizationRole::Viewer]);

        $response = $this->actingAs($viewer)->postJson("/api/v1/websites/{$website->id}/verification", [
            'method' => 'meta_tag',
        ]);

        $response->assertForbidden();
    }

    public function test_checking_before_verification_was_started_returns_not_found(): void
    {
        $website = Website::factory()->create();
        $manager = $this->managerFor($website);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification/check");

        $response->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_meta_tag_verification_succeeds_when_the_tag_is_present(): void
    {
        $website = Website::factory()->create(['domain' => 'verify-example.com', 'url' => 'https://verify-example.com']);
        $manager = $this->managerFor($website);
        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver);

        $start = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'meta_tag']);
        $token = $start->json('data.instructions.snippet');
        preg_match('/content="([^"]+)"/', $token, $matches);
        $token = $matches[1];

        Http::fake([
            'https://verify-example.com*' => Http::response(
                '<html><head><meta name="digiconnect-site-verification" content="'.$token.'"></head></html>',
                200,
            ),
        ]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification/check");

        $response->assertOk()->assertJsonPath('data.status', 'verified');
        $this->assertSame(WebsiteStatus::Verified, $website->fresh()->status);
    }

    public function test_meta_tag_verification_fails_and_records_a_reason_when_the_tag_is_missing(): void
    {
        $website = Website::factory()->create(['domain' => 'verify-example.com', 'url' => 'https://verify-example.com']);
        $manager = $this->managerFor($website);
        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver);
        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'meta_tag']);

        Http::fake(['https://verify-example.com*' => Http::response('<html><head></head></html>', 200)]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification/check");

        $response->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertNotNull($response->json('data.last_error'));
        $this->assertSame(WebsiteStatus::VerificationPending, $website->fresh()->status);
    }

    public function test_dns_txt_verification_succeeds_when_the_record_matches(): void
    {
        $website = Website::factory()->create(['domain' => 'verify-example.com', 'url' => 'https://verify-example.com']);
        $manager = $this->managerFor($website);

        $start = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'dns_txt']);
        $expectedValue = $start->json('data.instructions.record_value');

        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver(
            txtRecords: ['verify-example.com' => [$expectedValue]],
        ));

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification/check");

        $response->assertOk()->assertJsonPath('data.status', 'verified');
        $this->assertSame(WebsiteStatus::Verified, $website->fresh()->status);
    }

    public function test_dns_txt_verification_fails_when_no_record_matches(): void
    {
        $website = Website::factory()->create(['domain' => 'verify-example.com', 'url' => 'https://verify-example.com']);
        $manager = $this->managerFor($website);
        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'dns_txt']);
        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification/check");

        $response->assertOk()->assertJsonPath('data.status', 'failed');
    }

    public function test_html_file_verification_succeeds_when_the_file_content_matches(): void
    {
        $website = Website::factory()->create(['domain' => 'verify-example.com', 'url' => 'https://verify-example.com']);
        $manager = $this->managerFor($website);
        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver);

        $start = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'html_file']);
        $expectedContent = $start->json('data.instructions.content');
        $fileUrl = $start->json('data.instructions.url');

        Http::fake([$fileUrl => Http::response($expectedContent, 200)]);

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification/check");

        $response->assertOk()->assertJsonPath('data.status', 'verified');
    }

    public function test_switching_method_replaces_the_previous_verification_record(): void
    {
        $website = Website::factory()->create();
        $manager = $this->managerFor($website);
        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'meta_tag']);

        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'dns_txt']);

        $this->assertSame(1, $website->fresh()->verification()->count());
        $this->assertSame('dns_txt', $website->fresh()->verification->method->value);
    }

    public function test_verification_refuses_to_check_a_url_that_resolves_to_a_private_address(): void
    {
        // SSRF protection (spec §35) -- a verifier must not be usable to
        // probe internal infrastructure via an attacker-controlled domain.
        $website = Website::factory()->create(['domain' => 'internal-example.com', 'url' => 'https://internal-example.com']);
        $manager = $this->managerFor($website);
        $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification", ['method' => 'meta_tag']);
        $this->app->instance(DnsResolverContract::class, new FakeDnsResolver(
            addressRecords: ['internal-example.com' => ['127.0.0.1']],
        ));

        $response = $this->actingAs($manager)->postJson("/api/v1/websites/{$website->id}/verification/check");

        $response->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertStringContainsString('non-public address', $response->json('data.last_error'));
    }
}
