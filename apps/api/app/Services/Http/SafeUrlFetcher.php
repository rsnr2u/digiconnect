<?php

namespace App\Services\Http;

use App\Contracts\DnsResolverContract;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fetches a user-supplied URL while refusing to touch anything that
 * resolves to a private/loopback/reserved address (spec §35's SSRF
 * requirement is written for the crawler, but website verification
 * already fetches an attacker-influenced domain -- same class of risk,
 * addressed here so it isn't reintroduced when Phase 4 builds the
 * crawler proper; that phase should reuse this rather than re-solving
 * SSRF from scratch).
 */
class SafeUrlFetcher
{
    public function __construct(
        private readonly DnsResolverContract $resolver,
        private readonly int $timeoutSeconds = 5,
    ) {}

    /**
     * @throws SafeUrlFetchException
     */
    public function get(string $url): string
    {
        $this->assertSafe($url);

        try {
            $response = Http::withOptions(['allow_redirects' => false])
                ->timeout($this->timeoutSeconds)
                ->get($url);
        } catch (\Throwable $e) {
            throw new SafeUrlFetchException("Could not reach {$url}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            throw new SafeUrlFetchException("Request to {$url} returned HTTP {$response->status()}.");
        }

        return $response->body();
    }

    /**
     * Generic SSRF-safe HTTP call for callers that need more than a
     * plain GET (headers, a JSON/multipart body, a non-2xx response
     * inspected rather than thrown on) -- added for Phase 10's CMS
     * publishers, which authenticate to a user-supplied site URL. Same
     * safety check as `get()`, but returns the full response so the
     * caller can read status/body itself (a WordPress REST error still
     * has a useful JSON body on 4xx, which `get()`'s throw-on-failure
     * behavior would discard).
     *
     * @param  array<string, mixed>  $options  Laravel HTTP client options (json/multipart/headers/etc.)
     *
     * @throws SafeUrlFetchException
     */
    public function send(string $method, string $url, array $options = []): Response
    {
        $this->assertSafe($url);

        $timeout = $options['timeout'] ?? $this->timeoutSeconds;
        unset($options['timeout']);

        try {
            return Http::withOptions(['allow_redirects' => false])
                ->timeout($timeout)
                ->send($method, $url, $options);
        } catch (\Throwable $e) {
            throw new SafeUrlFetchException("Could not reach {$url}: {$e->getMessage()}", previous: $e);
        }
    }

    /**
     * @throws SafeUrlFetchException
     */
    public function assertSafe(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? null;

        if (! in_array($scheme, ['http', 'https'], true) || $host === null || $host === '') {
            throw new SafeUrlFetchException("Refusing to fetch {$url}: only plain http(s) URLs are allowed.");
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : $this->resolver->addressRecords($host);

        if ($ips === []) {
            throw new SafeUrlFetchException("Refusing to fetch {$url}: \"{$host}\" does not resolve.");
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new SafeUrlFetchException("Refusing to fetch {$url}: \"{$host}\" resolves to a non-public address.");
            }
        }
    }
}
