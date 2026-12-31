<?php

namespace App\Http\Controllers;

use App\Enums\IssueStatus;
use App\Models\Repository;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IssueController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(IssueStatus::class)],
        ]);

        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? null;
        $repository = Repository::current();

        return view('issues.index', [
            'repository' => $repository,
            'search' => $search,
            'status' => $status,
            'issues' => $repository?->issues()->listed()
                ->when($search !== '', fn ($query) => $query->search($search))
                ->when($status, fn ($query) => $query->where('status', $status))
                ->orderByDesc('github_updated_at')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }
}
