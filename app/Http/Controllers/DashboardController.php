<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Enums\ProcessStatus;
use App\Models\Repository;
use App\Support\ActivityFeed;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(ActivityFeed $feed): View
    {
        $repository = Repository::current();

        if ($repository === null) {
            return view('dashboard.empty', ['configured' => config('services.github.repository')]);
        }

        $total = $repository->issues()->listed()->count();
        $open = $repository->issues()->listed()->where('status', IssueStatus::Open)->count();

        return view('dashboard.show', [
            'repository' => $repository,
            'configured' => config('services.github.repository'),
            'total' => $total,
            'open' => $open,
            'closed' => $total - $open,
            'succeeded' => $repository->syncRuns()->where('status', ProcessStatus::Succeeded)->count(),
            'failed' => $repository->syncRuns()->where('status', ProcessStatus::Failed)->count(),
            'activeRun' => $repository->syncRuns()->whereNotNull('active_repository_id')->first(),
            'activity' => $feed->paginate($repository, 8),
        ]);
    }
}
