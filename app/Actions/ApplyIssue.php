<?php

namespace App\Actions;

use App\Enums\IssueChange;
use App\Models\Issue;
use App\Models\Repository;
use App\Services\Github\IssueData;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The only place that writes issues. Webhooks and syncs both use it, so the same
 * rules apply no matter where the data came from or in which order it arrived.
 */
class ApplyIssue
{
    /**
     * @param  CarbonInterface|null  $syncStartedAt  Set by a sync, null for a webhook.
     */
    public function apply(Repository $repository, IssueData $data, ?CarbonInterface $syncStartedAt = null): IssueChange
    {
        return DB::transaction(function () use ($repository, $data, $syncStartedAt) {
            $issue = $repository->issues()->firstOrCreate(
                ['github_id' => $data->githubId],
                $data->toAttributes(),
            );

            if ($issue->wasRecentlyCreated) {
                return IssueChange::Created;
            }

            // Lock the row so that a webhook and a sync cannot both compare
            // against the old version and then overwrite each other.
            $issue = Issue::query()->lockForUpdate()->findOrFail($issue->id);

            if ($this->isOutdated($issue, $data, $syncStartedAt)) {
                return IssueChange::Outdated;
            }

            $issue->fill([...$data->toAttributes(), 'removed_at' => null]);

            if (! $issue->isDirty()) {
                return IssueChange::Unchanged;
            }

            $issue->save();

            return IssueChange::Updated;
        }, attempts: 3);
    }

    public function remove(Repository $repository, int $githubId): IssueChange
    {
        $removed = $repository->issues()->listed()
            ->where('github_id', $githubId)
            ->update(['removed_at' => now()]);

        return $removed > 0 ? IssueChange::Removed : IssueChange::Unchanged;
    }

    private function isOutdated(Issue $issue, IssueData $data, ?CarbonInterface $syncStartedAt): bool
    {
        if ($issue->github_updated_at->greaterThan($data->updatedAt)) {
            return true;
        }

        // A deleted issue never comes back on GitHub, so a late webhook must not
        // restore it. A sync that started after the removal may, because then
        // GitHub really did list the issue.
        return $issue->removed_at !== null
            && ($syncStartedAt === null || $issue->removed_at->greaterThanOrEqualTo($syncStartedAt));
    }
}
