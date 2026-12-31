<?php

namespace App\Enums;

enum SyncTrigger: string
{
    case Connected = 'connected';
    case Manual = 'manual';
    case Scheduled = 'scheduled';
    case Retry = 'retry';

    public function label(): string
    {
        return match ($this) {
            self::Connected => 'First sync',
            self::Manual => 'Manual sync',
            self::Scheduled => 'Scheduled sync',
            self::Retry => 'Retried sync',
        };
    }
}
