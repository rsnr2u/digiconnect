<?php

namespace App\Enums;

/**
 * spec §17: "Statuses: Draft, In Review, Approved, Published, Archived."
 * `Generating`/`Failed` are added before "Draft" for the same reason
 * OpportunityStatus documents its own additions: the AI draft-generation
 * step needs an honest in-flight/failed state that isn't part of the
 * spec's human-review lifecycle -- a document only reaches Draft once
 * real AI-generated content actually exists.
 */
enum ContentDocumentStatus: string
{
    case Generating = 'generating';
    case Failed = 'failed';
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Generating => 'Generating',
            self::Failed => 'Failed',
            self::Draft => 'Draft',
            self::InReview => 'In Review',
            self::Approved => 'Approved',
            self::Published => 'Published',
            self::Archived => 'Archived',
        };
    }

    /**
     * spec §17's pipeline is a human-review workflow, not a free-for-all
     * status field -- Draft -> In Review -> Approved -> Published, with
     * Archived reachable from anywhere a document is done being worked
     * on. Enforced in UpdateContentDocumentStatusRequest, not just the
     * frontend (CLAUDE.md "display is not a gate").
     *
     * @return array<int, string>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::InReview->value, self::Archived->value],
            self::InReview => [self::Approved->value, self::Draft->value, self::Archived->value],
            self::Approved => [self::Published->value, self::InReview->value, self::Archived->value],
            self::Published => [self::Archived->value],
            self::Archived => [],
            self::Generating, self::Failed => [],
        };
    }
}
