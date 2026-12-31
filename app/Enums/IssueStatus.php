<?php

namespace App\Enums;

enum IssueStatus: string
{
    case Open = 'open';
    case Completed = 'completed';
    case NotPlanned = 'not_planned';
    case Duplicate = 'duplicate';

    /**
     * GitHub describes an issue with two fields: state and state_reason.
     */
    public static function fromGithub(string $state, ?string $reason): self
    {
        if ($state === 'open') {
            return self::Open;
        }

        return match ($reason) {
            'not_planned' => self::NotPlanned,
            'duplicate' => self::Duplicate,
            // Older closed issues have no reason. GitHub shows them as completed.
            default => self::Completed,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Completed => 'Completed',
            self::NotPlanned => 'Not planned',
            self::Duplicate => 'Duplicate',
        };
    }
}
