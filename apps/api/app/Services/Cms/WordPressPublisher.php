<?php

namespace App\Services\Cms;

use App\Contracts\CmsPublisherInterface;
use App\Exceptions\Cms\CmsPublishException;
use App\Models\CmsConnection;
use App\Models\ContentDocument;
use App\Services\Http\SafeUrlFetcher;
use App\Services\Http\SafeUrlFetchException;
use Illuminate\Http\Client\Response;

/**
 * spec §25's WordPress adapter -- talks to the site's own WP REST API
 * (`/wp-json/wp/v2/...`) using a WordPress Application Password (WP core
 * 5.6+, Users -> Profile -> Application Passwords on the target site) as
 * Basic Auth credentials. Application Passwords, not OAuth: a
 * self-hosted WordPress site has no OAuth authorization server of its
 * own, and Application Passwords are WP core's own recommended
 * mechanism for exactly this "a third-party app publishes on my behalf"
 * use case -- a real, working credential type, not a substitute standing
 * in for a missing OAuth implementation.
 *
 * Every outbound call goes through `SafeUrlFetcher`, the same SSRF
 * protection the crawler and website verification use (spec §35) --
 * `site_url` and `featured_image_url` are both attacker-influenced
 * user input.
 *
 * "update metadata where supported" (spec §25): WordPress core has no
 * standard `meta_description` REST field -- that's owned by whichever
 * SEO plugin (Yoast, RankMath, ...) the target site happens to run, each
 * with its own, undocumented-from-here REST shape. This maps the
 * content document's `meta_description` onto WP core's own `excerpt`
 * field instead (a real, standard field many themes already render as a
 * meta description) rather than guessing at a specific plugin's schema
 * -- a disclosed, deliberate scope decision, see docs/cms-integrations.md.
 */
class WordPressPublisher implements CmsPublisherInterface
{
    public function __construct(private readonly SafeUrlFetcher $fetcher) {}

    public function testConnection(CmsConnection $connection): CmsConnectionTestResult
    {
        try {
            $response = $this->fetcher->send('GET', "{$this->apiBase($connection)}/users/me", [
                'headers' => $this->authHeaders($connection),
            ]);
        } catch (SafeUrlFetchException $e) {
            return new CmsConnectionTestResult(ok: false, error: $e->getMessage());
        }

        if ($response->successful()) {
            return new CmsConnectionTestResult(ok: true);
        }

        return new CmsConnectionTestResult(ok: false, error: $this->describeError($response));
    }

    public function createPost(CmsConnection $connection, ContentDocument $document): CmsPublishResult
    {
        $response = $this->request($connection, 'POST', "{$this->apiBase($connection)}/posts", [
            'title' => $document->title ?? '',
            'content' => $document->body ?? '',
            'excerpt' => $document->meta_description ?? '',
            'slug' => $document->slug,
            'status' => 'draft',
        ]);

        return $this->toResult($response, 'create the post');
    }

    public function updatePost(CmsConnection $connection, ContentDocument $document, string $remotePostId): CmsPublishResult
    {
        $response = $this->request($connection, 'POST', "{$this->apiBase($connection)}/posts/{$remotePostId}", [
            'title' => $document->title ?? '',
            'content' => $document->body ?? '',
            'excerpt' => $document->meta_description ?? '',
            'slug' => $document->slug,
        ]);

        return $this->toResult($response, 'update the post');
    }

    public function publishPost(CmsConnection $connection, string $remotePostId): CmsPublishResult
    {
        $response = $this->request($connection, 'POST', "{$this->apiBase($connection)}/posts/{$remotePostId}", [
            'status' => 'publish',
        ]);

        return $this->toResult($response, 'publish the post');
    }

    public function uploadFeaturedImage(CmsConnection $connection, string $remotePostId, string $imageUrl): CmsPublishResult
    {
        try {
            $imageResponse = $this->fetcher->send('GET', $imageUrl);
        } catch (SafeUrlFetchException $e) {
            throw new CmsPublishException("Could not fetch the featured image to upload it: {$e->getMessage()}");
        }

        if ($imageResponse->failed()) {
            throw new CmsPublishException("Could not fetch the featured image: HTTP {$imageResponse->status()}.");
        }

        $contentType = $imageResponse->header('Content-Type') ?: 'application/octet-stream';
        $filename = basename(parse_url($imageUrl, PHP_URL_PATH) ?: '') ?: 'featured-image';

        try {
            $mediaResponse = $this->fetcher->send('POST', "{$this->apiBase($connection)}/media", [
                'headers' => [
                    ...$this->authHeaders($connection),
                    'Content-Type' => $contentType,
                    'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                ],
                'body' => $imageResponse->body(),
                'timeout' => 30,
            ]);
        } catch (SafeUrlFetchException $e) {
            throw new CmsPublishException("Could not upload the featured image: {$e->getMessage()}");
        }

        if ($mediaResponse->failed()) {
            throw new CmsPublishException('Could not upload the featured image: '.$this->describeError($mediaResponse));
        }

        $mediaId = (string) $mediaResponse->json('id');
        $mediaUrl = $mediaResponse->json('source_url');

        // Attach the uploaded media as the post's featured image -- two
        // real REST calls (upload, then attach), not one, because
        // WordPress's media and post-attachment endpoints are separate
        // resources.
        $attachResponse = $this->request($connection, 'POST', "{$this->apiBase($connection)}/posts/{$remotePostId}", [
            'featured_media' => (int) $mediaId,
        ]);

        if ($attachResponse->failed()) {
            throw new CmsPublishException('Uploaded the image but could not set it as the featured image: '.$this->describeError($attachResponse));
        }

        return new CmsPublishResult(remotePostId: $mediaId, remoteUrl: $mediaUrl);
    }

    /**
     * @param  array<string, mixed>  $json
     *
     * @throws CmsPublishException
     */
    private function request(CmsConnection $connection, string $method, string $url, array $json): Response
    {
        try {
            $response = $this->fetcher->send($method, $url, [
                'headers' => $this->authHeaders($connection),
                'json' => $json,
            ]);
        } catch (SafeUrlFetchException $e) {
            throw new CmsPublishException($e->getMessage());
        }

        return $response;
    }

    private function toResult(Response $response, string $action): CmsPublishResult
    {
        if ($response->failed()) {
            throw new CmsPublishException("Could not {$action}: ".$this->describeError($response));
        }

        return new CmsPublishResult(
            remotePostId: (string) $response->json('id'),
            remoteUrl: $response->json('link'),
        );
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(CmsConnection $connection): array
    {
        return [
            'Authorization' => 'Basic '.base64_encode("{$connection->username}:{$connection->application_password}"),
            'Accept' => 'application/json',
        ];
    }

    private function apiBase(CmsConnection $connection): string
    {
        return rtrim($connection->site_url, '/').'/wp-json/wp/v2';
    }

    /**
     * WordPress's own REST error shape is `{"code": "...", "message":
     * "...", "data": {"status": ...}}` -- surfaced directly when present
     * since it's already a human-readable reason, falling back to a bare
     * status code for a non-WP-shaped error body (a proxy/WAF page,
     * plain HTML, etc.).
     */
    private function describeError(Response $response): string
    {
        $message = $response->json('message');

        return is_string($message) && $message !== ''
            ? $message
            : "HTTP {$response->status()}.";
    }
}
