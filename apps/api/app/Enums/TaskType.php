<?php

namespace App\Enums;

/** spec §30's exact action list. */
enum TaskType: string
{
    case AnalyzePage = 'analyze_page';
    case GenerateContent = 'generate_content';
    case OptimizeMetadata = 'optimize_metadata';
    case AddInternalLink = 'add_internal_link';
    case CreateSchema = 'create_schema';
    case CreateContentBrief = 'create_content_brief';
    case PublishContent = 'publish_content';
    case MonitorKeyword = 'monitor_keyword';
    case RunGeoTest = 'run_geo_test';

    public function label(): string
    {
        return match ($this) {
            self::AnalyzePage => 'Analyze Page',
            self::GenerateContent => 'Generate Content',
            self::OptimizeMetadata => 'Optimize Metadata',
            self::AddInternalLink => 'Add Internal Link',
            self::CreateSchema => 'Create Schema',
            self::CreateContentBrief => 'Create Content Brief',
            self::PublishContent => 'Publish Content',
            self::MonitorKeyword => 'Monitor Keyword',
            self::RunGeoTest => 'Run GEO Test',
        };
    }

    /**
     * spec §50 V1 DoD item 17 "Convert opportunities into tasks" --
     * documented-assumption mapping from spec §12's 10 opportunity types
     * onto spec §30's coarser 9-action taxonomy (more than one
     * opportunity type reasonably maps to the same action).
     */
    public static function forOpportunityType(OpportunityType $type): self
    {
        return match ($type) {
            OpportunityType::MissingPage => self::GenerateContent,
            OpportunityType::WeakPage => self::GenerateContent,
            OpportunityType::KeywordGap => self::MonitorKeyword,
            OpportunityType::TopicGap => self::CreateContentBrief,
            OpportunityType::ContentGap => self::GenerateContent,
            OpportunityType::InternalLinkOpportunity => self::AddInternalLink,
            OpportunityType::SchemaOpportunity => self::CreateSchema,
            OpportunityType::LocalSeoOpportunity => self::OptimizeMetadata,
            OpportunityType::CompetitorGap => self::CreateContentBrief,
            OpportunityType::AiVisibilityGap => self::RunGeoTest,
        };
    }
}
