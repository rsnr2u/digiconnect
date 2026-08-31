<?php

namespace App\Enums;

/** spec §30's exact status list. */
enum TaskStatus: string
{
    case Recommended = 'recommended';
    case Queued = 'queued';
    case InProgress = 'in_progress';
    case AwaitingApproval = 'awaiting_approval';
    case Completed = 'completed';
    case Dismissed = 'dismissed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Recommended => 'Recommended',
            self::Queued => 'Queued',
            self::InProgress => 'In Progress',
            self::AwaitingApproval => 'Awaiting Approval',
            self::Completed => 'Completed',
            self::Dismissed => 'Dismissed',
            self::Failed => 'Failed',
        };
    }

    /**
     * A linear working lifecycle (Recommended -> Queued -> In Progress ->
     * Awaiting Approval -> Completed), same "documented assumption"
     * shape as OpportunityStatus/ContentDocumentStatus's own transition
     * graphs -- spec §30 lists the statuses but not the graph between
     * them. Dismissed/Failed are reachable from any non-terminal state
     * (a task can be abandoned or fail at any point); terminal states
     * have no way out, matching every other status enum in this project.
     *
     * @return array<int, string>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Recommended => [self::Queued->value, self::Dismissed->value],
            self::Queued => [self::InProgress->value, self::Dismissed->value],
            self::InProgress => [self::AwaitingApproval->value, self::Completed->value, self::Failed->value, self::Dismissed->value],
            self::AwaitingApproval => [self::Completed->value, self::InProgress->value, self::Dismissed->value],
            self::Completed, self::Dismissed, self::Failed => [],
        };
    }
}
