<?php

namespace App\Enums;

enum AiRunStatus: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Succeeded => 'Succeeded',
            self::Failed => 'Failed',
            self::Unavailable => 'Unavailable',
        };
    }
}
