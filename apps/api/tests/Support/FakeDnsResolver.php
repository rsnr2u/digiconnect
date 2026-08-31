<?php

namespace Tests\Support;

use App\Contracts\DnsResolverContract;

/**
 * Test double for DnsResolverContract -- real DNS lookups are network
 * calls that would make tests flaky and offline-hostile (see
 * App\Contracts\DnsResolverContract's own docblock).
 */
class FakeDnsResolver implements DnsResolverContract
{
    /**
     * @param  array<string, array<int, string>>  $txtRecords
     * @param  array<string, array<int, string>>  $addressRecords
     */
    public function __construct(
        private readonly array $txtRecords = [],
        private readonly array $addressRecords = [],
    ) {}

    public function txtRecords(string $host): array
    {
        return $this->txtRecords[$host] ?? [];
    }

    public function addressRecords(string $host): array
    {
        return $this->addressRecords[$host] ?? ['93.184.216.34'];
    }
}
