<?php

namespace App\Services\WebsiteVerification\Verifiers;

use App\Contracts\WebsiteVerifierContract;
use App\Enums\VerificationMethod;
use App\Exceptions\VerificationCheckFailedException;
use App\Models\Website;
use App\Models\WebsiteVerification;
use App\Services\Http\SafeUrlFetcher;
use App\Services\Http\SafeUrlFetchException;

class HtmlFileVerifier implements WebsiteVerifierContract
{
    public function __construct(private readonly SafeUrlFetcher $fetcher) {}

    public function method(): VerificationMethod
    {
        return VerificationMethod::HtmlFile;
    }

    public function instructions(Website $website, WebsiteVerification $verification): array
    {
        $filename = $this->filename($verification->token);

        return [
            'method' => $this->method()->value,
            'summary' => "Upload a file named exactly \"{$filename}\" to your website's root directory, then run the check.",
            'filename' => $filename,
            'url' => $this->fileUrl($website, $filename),
            'content' => $this->expectedContent($verification->token),
        ];
    }

    public function verify(Website $website, WebsiteVerification $verification): bool
    {
        $filename = $this->filename($verification->token);

        try {
            $body = $this->fetcher->get($this->fileUrl($website, $filename));
        } catch (SafeUrlFetchException $e) {
            throw new VerificationCheckFailedException($e->getMessage(), previous: $e);
        }

        return trim($body) === $this->expectedContent($verification->token);
    }

    private function filename(string $token): string
    {
        return "digiconnect-verification-{$token}.html";
    }

    private function expectedContent(string $token): string
    {
        return "digiconnect-site-verification={$token}";
    }

    private function fileUrl(Website $website, string $filename): string
    {
        $scheme = parse_url($website->url, PHP_URL_SCHEME) ?: 'https';

        return "{$scheme}://{$website->domain}/{$filename}";
    }
}
