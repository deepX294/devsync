<?php

namespace App\Enums;

/**
 * What applying an incoming issue did to the local copy.
 */
enum IssueChange: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
    case Removed = 'removed';
    case Outdated = 'outdated';
}
