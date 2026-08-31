<?php

namespace App\Services\WebsiteVerification\Verifiers;

use App\Contracts\DnsResolverContract;
use App\Contracts\WebsiteVerifierContract;
use App\Enums\VerificationMethod;
use App\Models\Website;
use App\Models\WebsiteVerification;

class DnsTxtVerifier implements WebsiteVerifierContract
{
    public function __construct(private readonly DnsResolverContract $resolver) {}

    public function method(): VerificationMethod
    {
        return VerificationMethod::DnsTxt;
    }

    public function instructions(Website $website, WebsiteVerification $verification): array
    {
        return [
            'method' => $this->method()->value,
            'summary' => "Add a TXT record at {$website->domain} with your DNS provider, then run the check.",
            'record_host' => $website->domain,
            'record_type' => 'TXT',
            'record_value' => $this->expectedValue($verification->token),
        ];
    }

    public function verify(Website $website, WebsiteVerification $verification): bool
    {
        $expected = $this->expectedValue($verification->token);

        foreach ($this->resolver->txtRecords($website->domain) as $record) {
            if (trim($record) === $expected) {
                return true;
            }
        }

        return false;
    }

    private function expectedValue(string $token): string
    {
        return "digiconnect-site-verification={$token}";
    }
}
