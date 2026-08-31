<?php

namespace App\Enums;

/**
 * Website ownership verification methods (spec §8). Each has a matching
 * `App\Services\WebsiteVerification\Verifiers\*Verifier` implementing
 * `WebsiteVerifierContract`, bound and tagged in AppServiceProvider.
 */
enum VerificationMethod: string
{
    case MetaTag = 'meta_tag';
    case DnsTxt = 'dns_txt';
    case HtmlFile = 'html_file';

    public function label(): string
    {
        return match ($this) {
            self::MetaTag => 'HTML meta tag',
            self::DnsTxt => 'DNS TXT record',
            self::HtmlFile => 'HTML file upload',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
