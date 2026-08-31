<?php

namespace App\Enums;

/**
 * A connection starts `Pending` the moment credentials are saved (spec
 * §25 "connect WordPress") and only becomes `Connected` once "test
 * connection" actually succeeds against the real site -- saving
 * credentials is never itself treated as proof they work (CLAUDE.md
 * "never claim an integration works without actually testing it").
 */
enum CmsConnectionStatus: string
{
    case Pending = 'pending';
    case Connected = 'connected';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Connected => 'Connected',
            self::Error => 'Error',
        };
    }
}
