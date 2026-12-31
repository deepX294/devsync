<?php

namespace App\Actions;

use App\Enums\IssueChange;
use App\Models\SyncRun;
use App\Services\Github\GithubClient;
use Illuminate\Support\Facades\DB;

/**
 * Compares every issue on GitHub with the local copy. Running it twice is safe:
 * the second run finds nothing to change.
 */
class RunSync
{
    public function __construct(
        private readonly GithubClient $github,
        private readonly ApplyIssue $applyIssue,
    ) {}

    public function run(SyncRun $run): void
    {
        $repository = $run->repository;
        $startedAt = now()->toImmutable()->startOfSecond();
        $seen = [];
        $created = $updated = 0;

        // Each issue is saved in its own short transaction. No transaction stays
        // open while waiting for GitHub.
        foreach ($this->github->issues($repository->full_name) as $page) {
            foreach ($page as $data) {
                $change = $this->applyIssue->apply($repository, $data, $startedAt);

                $seen[] = $data->githubId;
                $created += (int) ($change === IssueChange::Created);
                $updated += (int) ($change === IssueChange::Updated);
            }
        }

        // Reached only after the last page, so a sync that fails halfway never
        // marks the issues it did not get to as removed.
        DB::transaction(function () use ($run, $repository, $startedAt, $seen, $created, $updated) {
            $removed = $repository->issues()->listed()
                ->whereNotIn('github_id', $seen)
                // Skip issues that a webhook added while the sync was running.
                ->where('created_at', '<', $startedAt)
                ->update(['removed_at' => now()]);

            $repository->update(['last_synced_at' => now()]);

            $run->markSucceeded([
                'issues_seen' => count($seen),
                'issues_created' => $created,
                'issues_updated' => $updated,
                'issues_removed' => $removed,
            ]);
        });
    }
}
