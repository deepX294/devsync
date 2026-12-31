<?php

namespace App\Actions;

use App\Enums\ProcessStatus;
use App\Enums\SyncTrigger;
use App\Jobs\SyncRepositoryIssues;
use App\Models\Repository;
use App\Models\SyncRun;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class StartSync
{
    /** Longer than the longest wait between two attempts (one hour). */
    private const ABANDONED_AFTER_HOURS = 2;

    /**
     * Returns null when this repository already has an active sync.
     */
    public function start(Repository $repository, SyncTrigger $trigger): ?SyncRun
    {
        $this->closeAbandonedRun($repository);

        try {
            // The run and its queue job are stored together or not at all.
            return DB::transaction(function () use ($repository, $trigger) {
                $run = $repository->syncRuns()->create([
                    'active_repository_id' => $repository->id,
                    'triggered_by' => $trigger,
                    'status' => ProcessStatus::Queued,
                ]);

                SyncRepositoryIssues::dispatch($run->id);

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * If the queue was cleared by hand, its run would block syncing forever.
     */
    private function closeAbandonedRun(Repository $repository): void
    {
        $repository->syncRuns()
            ->whereNotNull('active_repository_id')
            ->where('updated_at', '<', now()->subHours(self::ABANDONED_AFTER_HOURS))
            ->first()
            ?->markFailed('The sync stopped without finishing.');
    }
}
