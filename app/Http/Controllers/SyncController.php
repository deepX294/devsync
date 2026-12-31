<?php

namespace App\Http\Controllers;

use App\Actions\StartSync;
use App\Enums\ProcessStatus;
use App\Enums\SyncTrigger;
use App\Models\Repository;
use App\Models\SyncRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class SyncController extends Controller
{
    /**
     * Polled by the dashboard while a sync is active.
     */
    public function show(): JsonResponse
    {
        return response()->json([
            'active' => (bool) Repository::live()?->syncRuns()->whereNotNull('active_repository_id')->exists(),
        ]);
    }

    public function store(StartSync $startSync): RedirectResponse
    {
        return $this->start($startSync, SyncTrigger::Manual);
    }

    /**
     * A retry is a new run, so the failed one stays in the history.
     */
    public function retry(SyncRun $syncRun, StartSync $startSync): RedirectResponse
    {
        abort_unless($syncRun->status === ProcessStatus::Failed, 409);
        abort_unless($syncRun->repository_id === Repository::live()?->id, 404);

        return $this->start($startSync, SyncTrigger::Retry);
    }

    private function start(StartSync $startSync, SyncTrigger $trigger): RedirectResponse
    {
        $repository = Repository::live() ?? abort(404);

        return $startSync->start($repository, $trigger)
            ? back()->with('status', 'Sync queued.')
            : back()->with('error', 'A sync is already in progress.');
    }
}
