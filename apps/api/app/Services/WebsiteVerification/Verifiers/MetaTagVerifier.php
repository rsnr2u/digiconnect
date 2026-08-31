<?php

namespace App\Services\WebsiteVerification\Verifiers;

use App\Contracts\WebsiteVerifierContract;
use App\Enums\VerificationMethod;
use App\Exceptions\VerificationCheckFailedException;
use App\Models\Website;
use App\Models\WebsiteVerification;
use App\Services\Http\SafeUrlFetcher;
use App\Services\Http\SafeUrlFetchException;
use DOMDocument;
use DOMElement;

class MetaTagVerifier implements WebsiteVerifierContract
{
    private const string META_NAME = 'digiconnect-site-verification';

    public function __construct(private readonly SafeUrlFetcher $fetcher) {}

    public function method(): VerificationMethod
    {
        return VerificationMethod::MetaTag;
    }

    public function instructions(Website $website, WebsiteVerification $verification): array
    {
        return [
            'method' => $this->method()->value,
            'summary' => "Add this tag to the <head> of your homepage ({$website->url}), then run the check.",
            'snippet' => sprintf('<meta name="%s" content="%s" />', self::META_NAME, $verification->token),
        ];
    }

    public function verify(Website $website, WebsiteVerification $verification): bool
    {
        try {
            $html = $this->fetcher->get($website->url);
        } catch (SafeUrlFetchException $e) {
            throw new VerificationCheckFailedException($e->getMessage(), previous: $e);
        }

        return $this->hasMatchingMetaTag($html, $verification->token);
    }

    private function hasMatchingMetaTag(string $html, string $token): bool
    {
        $previousSetting = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        // Malformed HTML on a real-world site shouldn't blow up the
        // check -- DOMDocument recovers what it can; errors are
        // discarded via libxml_use_internal_errors above.
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        foreach ($document->getElementsByTagName('meta') as $meta) {
            /** @var DOMElement $meta */
            if (strtolower($meta->getAttribute('name')) === self::META_NAME
                && trim($meta->getAttribute('content')) === $token) {
                return true;
            }
        }

        return false;
    }
}
