<?php

namespace App\Enums;

/**
 * Matches the analyzer categories in apps/intelligence/app/seo/analyzers/
 * one-for-one (spec §10) -- both sides of the boundary use the exact same
 * string values, checked by `tests/Feature/AnalyzeWebsiteJobTest.php`.
 */
enum FindingCategory: string
{
    case Technical = 'technical';
    case Metadata = 'metadata';
    case Content = 'content';
    case Headings = 'headings';
    case Links = 'links';
    case Images = 'images';
    case Schema = 'schema';
    // Phase 9 (spec §22/§23): AeoAnalyzer/LocalSeoAnalyzer's own finding
    // categories (apps/intelligence/app/seo/analyzers/aeo.py,local_seo.py).
    case Aeo = 'aeo';
    case LocalSeo = 'local_seo';

    public function label(): string
    {
        return match ($this) {
            self::Technical => 'Technical',
            self::Metadata => 'Metadata',
            self::Content => 'Content',
            self::Headings => 'Headings',
            self::Links => 'Links',
            self::Images => 'Images',
            self::Schema => 'Schema',
            self::Aeo => 'AEO',
            self::LocalSeo => 'Local SEO',
        };
    }
}
