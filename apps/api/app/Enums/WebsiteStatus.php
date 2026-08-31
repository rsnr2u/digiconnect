<?php

namespace App\Enums;

/**
 * Website lifecycle (spec §7):
 *
 *   Created -> VerificationPending -> Verified -> Crawling -> Analyzing -> Ready
 *
 * Phase 3 moves a website through Created/VerificationPending/Verified.
 * Phase 4 (the crawler) sets Crawling transiently while a crawl_run is
 * active. Phase 5 (the SEO engine) is what finally makes Analyzing/Ready
 * real: a successful crawl auto-chains into `AnalyzeWebsiteJob`, which
 * sets Analyzing while it runs and Ready once a score exists. Any
 * failure along the way (crawl or analysis) falls back to Verified --
 * the last state that's actually still true -- rather than getting stuck
 * on a transient state or advancing to Ready without a real score behind
 * it. See docs/seo-engine.md.
 */
enum WebsiteStatus: string
{
    case Created = 'created';
    case VerificationPending = 'verification_pending';
    case Verified = 'verified';
    case Crawling = 'crawling';
    case Analyzing = 'analyzing';
    case Ready = 'ready';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::VerificationPending => 'Verification Pending',
            self::Verified => 'Verified',
            self::Crawling => 'Crawling',
            self::Analyzing => 'Analyzing',
            self::Ready => 'Ready',
        };
    }

    /**
     * A crawl needs a verified site to fetch -- a website still in
     * Created/VerificationPending has no confirmed owner yet.
     */
    public function canBeCrawled(): bool
    {
        return match ($this) {
            self::Created, self::VerificationPending => false,
            default => true,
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
