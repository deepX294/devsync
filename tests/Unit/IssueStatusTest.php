<?php

namespace Tests\Unit;

use App\Enums\IssueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IssueStatusTest extends TestCase
{
    #[DataProvider('githubStates')]
    public function test_it_maps_github_states(string $state, ?string $reason, IssueStatus $expected): void
    {
        $this->assertSame($expected, IssueStatus::fromGithub($state, $reason));
    }

    public static function githubStates(): array
    {
        return [
            'open' => ['open', null, IssueStatus::Open],
            'reopened' => ['open', 'reopened', IssueStatus::Open],
            'completed' => ['closed', 'completed', IssueStatus::Completed],
            'not planned' => ['closed', 'not_planned', IssueStatus::NotPlanned],
            'duplicate' => ['closed', 'duplicate', IssueStatus::Duplicate],
            'closed before reasons existed' => ['closed', null, IssueStatus::Completed],
        ];
    }
}
