<?php

namespace App\Enums;

/**
 * Shared by sync runs and webhook deliveries.
 */
enum ProcessStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Retrying = 'retrying';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Ignored = 'ignored';

    public function isFinished(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::Ignored], true);
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
