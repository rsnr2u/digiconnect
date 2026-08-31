<?php

namespace App\Enums;

/**
 * A single crawl run's own status (spec §40 Phase 4 "crawl status") --
 * distinct from `WebsiteStatus`, which only reflects "a crawl is
 * currently in progress" (`Crawling`) transiently while one of these runs.
 * See docs/database.md for why the two aren't the same field.
 */
enum CrawlStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }

    public function isFinished(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }
}
