<?php

namespace App\Http\Controllers;

use App\Enums\ProcessStatus;
use App\Models\Repository;
use App\Support\ActivityFeed;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function __invoke(Request $request, ActivityFeed $feed): View
    {
        $status = $request->validate([
            'status' => ['nullable', Rule::enum(ProcessStatus::class)],
        ])['status'] ?? null;

        $repository = Repository::current();

        return view('activity.index', [
            'repository' => $repository,
            'status' => $status,
            'activity' => $repository
                ? $feed->paginate($repository, 25, $status ? ProcessStatus::from($status) : null)
                : null,
        ]);
    }
}
