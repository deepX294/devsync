<?php

namespace App\Http\Controllers;

use App\Actions\StartSync;
use App\Enums\SyncTrigger;
use App\Models\Repository;
use App\Services\Github\GithubClient;
use App\Services\Github\GithubException;
use Illuminate\Http\RedirectResponse;

class RepositoryController extends Controller
{
    /**
     * Connects the repository named in .env. The name is not taken from the
     * request, so the form cannot be used to read any other repository.
     */
    public function store(GithubClient $github, StartSync $startSync): RedirectResponse
    {
        try {
            $data = $github->repository((string) config('services.github.repository'));
        } catch (GithubException $e) {
            return redirect()->route('dashboard')->with('error', $e->getMessage());
        }

        $repository = Repository::query()->updateOrCreate(
            ['github_id' => $data['id']],
            ['full_name' => $data['full_name']],
        );

        $startSync->start($repository, SyncTrigger::Connected);

        return redirect()->route('dashboard')->with('status', "Connected {$repository->full_name}.");
    }
}
