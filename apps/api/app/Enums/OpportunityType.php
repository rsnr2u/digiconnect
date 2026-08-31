<?php

namespace App\Enums;

/**
 * Matches apps/intelligence's opportunity detector output one-for-one
 * (spec §12). All 10 spec §12 types are defined here even though Phase 6
 * only ships detectors for 4 of them (WeakPage/InternalLinkOpportunity/
 * SchemaOpportunity/LocalSeoOpportunity) -- the rest need keyword data
 * (Phase 8), competitor data (Phase 8), or GEO/AEO run data (Phase 9)
 * that don't exist yet. See docs/opportunity-engine.md. Defining the
 * full enum now means the column never needs a breaking migration when
 * those detectors are added later.
 */
enum OpportunityType: string
{
    case MissingPage = 'missing_page';
    case WeakPage = 'weak_page';
    case KeywordGap = 'keyword_gap';
    case TopicGap = 'topic_gap';
    case ContentGap = 'content_gap';
    case InternalLinkOpportunity = 'internal_link_opportunity';
    case SchemaOpportunity = 'schema_opportunity';
    case LocalSeoOpportunity = 'local_seo_opportunity';
    case CompetitorGap = 'competitor_gap';
    case AiVisibilityGap = 'ai_visibility_gap';

    public function label(): string
    {
        return match ($this) {
            self::MissingPage => 'Missing Page',
            self::WeakPage => 'Weak Page',
            self::KeywordGap => 'Keyword Gap',
            self::TopicGap => 'Topic Gap',
            self::ContentGap => 'Content Gap',
            self::InternalLinkOpportunity => 'Internal Link Opportunity',
            self::SchemaOpportunity => 'Schema Opportunity',
            self::LocalSeoOpportunity => 'Local SEO Opportunity',
            self::CompetitorGap => 'Competitor Gap',
            self::AiVisibilityGap => 'AI Visibility Gap',
        };
    }
}
