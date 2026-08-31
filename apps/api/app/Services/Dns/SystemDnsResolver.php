<?php

namespace App\Services\Dns;

use App\Contracts\DnsResolverContract;

class SystemDnsResolver implements DnsResolverContract
{
    public function txtRecords(string $host): array
    {
        $records = @dns_get_record($host, DNS_TXT) ?: [];

        return array_values(array_filter(array_map(
            fn (array $record) => $record['txt'] ?? null,
            $records,
        )));
    }

    public function addressRecords(string $host): array
    {
        $records = @dns_get_record($host, DNS_A + DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(
            fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null,
            $records,
        )));
    }
}
