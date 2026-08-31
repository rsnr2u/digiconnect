<?php

namespace App\Enums;

enum ContentBriefStatus: string
{
    case Generating = 'generating';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Generating => 'Generating',
            self::Ready => 'Ready',
            self::Failed => 'Failed',
        };
    }
}
