<?php

namespace App\Contracts;

/**
 * Isolates real DNS lookups behind an interface so both DnsTxtVerifier
 * and SafeUrlFetcher's SSRF host check are testable without a real
 * network call (dns_get_record hits actual DNS and would make tests
 * flaky/offline-hostile). See App\Services\Dns\SystemDnsResolver for the
 * real implementation and tests/Feature for a fake bound in-test.
 */
interface DnsResolverContract
{
    /**
     * @return array<int, string> raw TXT record values for $host
     */
    public function txtRecords(string $host): array;

    /**
     * @return array<int, string> A and AAAA record IP addresses for $host
     */
    public function addressRecords(string $host): array;
}
