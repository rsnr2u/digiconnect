<?php

namespace App\Contracts;

use App\Enums\VerificationMethod;
use App\Exceptions\VerificationCheckFailedException;
use App\Models\Website;
use App\Models\WebsiteVerification;

/**
 * Website ownership verification, one implementation per
 * App\Enums\VerificationMethod (spec §8):
 *
 *   WebsiteVerificationService
 *       |
 *       +-- MetaTagVerifier
 *       +-- DnsTxtVerifier
 *       +-- HtmlFileVerifier
 */
interface WebsiteVerifierContract
{
    public function method(): VerificationMethod;

    /**
     * What the user needs to do/see to complete this method -- shape
     * varies per method (a DNS record vs. a file to upload), so this is
     * an open array rather than a fixed DTO.
     *
     * @return array<string, mixed>
     */
    public function instructions(Website $website, WebsiteVerification $verification): array;

    /**
     * @throws VerificationCheckFailedException when the check itself
     *                                          couldn't be completed (fetch/DNS failure) -- return false,
     *                                          don't throw, when the check completed but the token simply
     *                                          isn't there yet.
     */
    public function verify(Website $website, WebsiteVerification $verification): bool;
}
