<?php

namespace Tests\Feature\Pages;

use App\Actions\ApplyIssue;
use App\Models\Repository;
use App\Models\User;
use App\Services\Github\IssueData;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GithubFixtures;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use GithubFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_every_page_works_before_a_repository_is_connected(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertSee('Connect octo-dev/sandbox');
        $this->get('/issues')->assertOk()->assertSee('No repository connected');
        $this->get('/activity')->assertOk()->assertSee('Nothing has happened yet');
        $this->get('/sync')->assertExactJson(['active' => false]);
    }

    public function test_the_dashboard_shows_counts_and_an_active_sync(): void
    {
        $repository = $this->repositoryWithIssues();
        $this->activeRun($repository)->markFailed('GitHub had a server error.');
        $this->activeRun($repository);

        $this->get('/dashboard')->assertOk()
            ->assertViewHas(['total' => 3, 'open' => 2, 'closed' => 1, 'succeeded' => 0, 'failed' => 1])
            ->assertSee('Sync in progress')
            ->assertDontSee('Demo data');
        $this->get('/sync')->assertExactJson(['active' => true]);
    }

    public function test_demo_data_is_labelled_and_replaced_by_live_data(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);
        $this->assertDatabaseCount('repositories', 1);

        foreach (['/dashboard', '/issues', '/activity'] as $page) {
            $this->get($page)->assertOk()->assertSee('Demo data.')->assertDontSee('Retry</button>', false);
        }

        $this->connectedRepository();
        $this->get('/dashboard')->assertSee('octo-dev/sandbox')->assertDontSee('Demo data');
        $this->assertSame(2, Repository::count());
    }

    public function test_issues_can_be_searched_and_filtered(): void
    {
        $this->repositoryWithIssues();

        $this->assertSame([1], $this->listed('?search=100%25'));
        $this->assertSame([2], $this->listed('?search=%232'));
        $this->assertSame([3], $this->listed('?status=completed'));
        $this->assertSame([], $this->listed('?search=nothing'));
        $this->get('/issues?search=nothing')->assertSee('No matching issues');
        $this->get('/issues?status=bogus')->assertSessionHasErrors('status');
    }

    public function test_titles_from_github_are_escaped(): void
    {
        $this->repositoryWithIssues();

        $this->get('/issues')->assertDontSee('<script>alert', false)->assertSee('&lt;script&gt;alert', false);
    }

    public function test_the_activity_log_shows_errors_and_can_be_filtered(): void
    {
        $repository = $this->connectedRepository();
        $failed = $this->activeRun($repository);
        $failed->markFailed('GitHub had a server error.');

        $this->get('/activity?status=failed')->assertOk()
            ->assertSee('Manual sync')
            ->assertSee('GitHub had a server error.')
            ->assertSee("/sync-runs/{$failed->id}/retry");
        $this->get('/activity?status=succeeded')->assertSee('No activity with this status');
    }

    public function test_pages_send_security_headers(): void
    {
        $this->get('/dashboard')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    private function repositoryWithIssues(): Repository
    {
        $repository = $this->connectedRepository();

        foreach ([
            $this->githubIssue(1, ['title' => 'Progress stuck at 100%']),
            $this->githubIssue(2, ['title' => '<script>alert(1)</script>']),
            $this->githubIssue(3, ['title' => 'Took 1000 seconds', 'state' => 'closed', 'closed_at' => '2026-01-02T10:00:00Z']),
        ] as $issue) {
            app(ApplyIssue::class)->apply($repository, IssueData::fromGithub($issue));
        }

        return $repository;
    }

    /** @return list<int> */
    private function listed(string $query): array
    {
        return $this->get('/issues'.$query)->assertOk()->viewData('issues')->pluck('number')->all();
    }
}
