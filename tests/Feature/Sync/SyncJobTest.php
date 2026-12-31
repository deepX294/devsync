<?php

namespace Tests\Feature\Sync;

use App\Enums\IssueStatus;
use App\Enums\ProcessStatus;
use App\Jobs\SyncRepositoryIssues;
use App\Models\Issue;
use App\Models\Repository;
use App\Models\SyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\GithubFixtures;
use Tests\TestCase;

class SyncJobTest extends TestCase
{
    use GithubFixtures, RefreshDatabase;

    private Repository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = $this->connectedRepository();
    }

    public function test_it_stores_issues_and_records_the_result(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([
            $this->githubIssue(1),
            $this->githubIssue(2, ['state' => 'closed', 'state_reason' => 'not_planned', 'closed_at' => '2026-01-02T10:00:00Z', 'user' => null]),
        ])]);

        [$run, $job] = $this->runJob();

        $job->assertNotFailed()->assertNotReleased();
        $this->assertSame(ProcessStatus::Succeeded, $run->status);
        $this->assertSame([2, 2, 0, 0], [$run->issues_seen, $run->issues_created, $run->issues_updated, $run->issues_removed]);
        $this->assertNull($run->active_repository_id);
        $this->assertNotNull($this->repository->refresh()->last_synced_at);
        $this->assertSame(IssueStatus::NotPlanned, Issue::firstWhere('number', 2)->status);
        $this->assertNull(Issue::firstWhere('number', 2)->author);
    }

    public function test_syncing_twice_changes_nothing_the_second_time(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([$this->githubIssue(1), $this->githubIssue(2)])]);

        $this->runJob();
        [$run] = $this->runJob();

        $this->assertDatabaseCount('issues', 2);
        $this->assertSame([2, 0, 0, 0], [$run->issues_seen, $run->issues_created, $run->issues_updated, $run->issues_removed]);
    }

    public function test_it_repairs_changes_whose_webhooks_were_missed(): void
    {
        Http::fake([self::ISSUES_URL => Http::sequence()
            ->push([$this->githubIssue(1), $this->githubIssue(2)])
            ->push([
                $this->githubIssue(1, ['title' => 'New title', 'updated_at' => '2026-01-05T10:00:00Z']),
                $this->githubIssue(3),
            ]),
        ]);

        $this->runJob();
        $this->travel(1)->minutes();
        [$run] = $this->runJob();

        $this->assertSame([2, 1, 1, 1], [$run->issues_seen, $run->issues_created, $run->issues_updated, $run->issues_removed]);
        $this->assertSame('New title', Issue::firstWhere('number', 1)->title);
        $this->assertNotNull(Issue::firstWhere('number', 2)->removed_at);
    }

    public function test_it_does_not_overwrite_newer_data_from_a_webhook(): void
    {
        Http::fake([self::ISSUES_URL => Http::sequence()
            ->push([$this->githubIssue(1, ['title' => 'Newer', 'updated_at' => '2026-01-09T10:00:00Z'])])
            ->push([$this->githubIssue(1, ['title' => 'Older'])]),
        ]);

        $this->runJob();
        $this->runJob();

        $this->assertSame('Newer', Issue::sole()->title);
    }

    public function test_a_sync_that_fails_halfway_does_not_remove_unseen_issues(): void
    {
        Http::fake([self::ISSUES_URL => Http::sequence()
            ->push([$this->githubIssue(1), $this->githubIssue(2)])
            ->push([$this->githubIssue(1)], 200, ['Link' => '<x>; rel="next"'])
            ->push([], 500),
        ]);

        $this->runJob();
        $this->travel(1)->minutes();
        [$run] = $this->runJob();

        $this->assertSame(ProcessStatus::Retrying, $run->status);
        $this->assertSame(2, Issue::query()->listed()->count());
    }

    #[DataProvider('attempts')]
    public function test_temporary_errors_are_retried_with_increasing_delays(int $attempt, int $delay): void
    {
        Http::fake([self::ISSUES_URL => Http::response([], 503)]);

        [$run, $job] = $this->runJob($attempt);

        $job->assertReleased($delay)->assertNotFailed();
        $this->assertSame(ProcessStatus::Retrying, $run->status);
        $this->assertSame($attempt, $run->attempts);
        $this->assertNotNull($run->retry_at);
        // Still active, so no second sync can start while this one waits.
        $this->assertSame($this->repository->id, $run->active_repository_id);
    }

    public static function attempts(): array
    {
        return [[1, 30], [2, 120], [3, 300], [4, 900]];
    }

    public function test_retries_stop_after_the_last_attempt(): void
    {
        Http::fake([self::ISSUES_URL => Http::failedConnection()]);

        [$run, $job] = $this->runJob(attempt: 5);

        $job->assertFailed()->assertNotReleased();
        $this->assertSame(ProcessStatus::Failed, $run->status);
        $this->assertSame('GitHub did not respond in time.', $run->error_message);
        $this->assertNull($run->active_repository_id);
    }

    public function test_permanent_errors_fail_without_a_retry(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([], 401)]);

        [$run, $job] = $this->runJob();

        $job->assertFailed()->assertNotReleased();
        $this->assertSame(ProcessStatus::Failed, $run->status);
    }

    public function test_a_rate_limit_waits_as_long_as_github_asks(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([], 429, ['Retry-After' => '1234'])]);

        [, $job] = $this->runJob();

        $job->assertReleased(1234);
    }

    public function test_unexpected_errors_do_not_show_details_in_the_ui(): void
    {
        Http::fake([self::ISSUES_URL => fn () => throw new RuntimeException('SQL and secrets')]);
        $run = $this->activeRun($this->repository);

        try {
            app()->call([(new SyncRepositoryIssues($run->id))->withFakeQueueInteractions(), 'handle']);
            $this->fail('The exception must reach Laravel so that it is logged and retried.');
        } catch (RuntimeException) {
            $this->assertSame(ProcessStatus::Retrying, $run->refresh()->status);
        }

        (new SyncRepositoryIssues($run->id))->failed(new RuntimeException('SQL and secrets'));

        $this->assertSame(ProcessStatus::Failed, $run->refresh()->status);
        $this->assertStringNotContainsString('secrets', $run->error_message);
    }

    public function test_a_finished_run_is_not_processed_again(): void
    {
        $run = $this->activeRun($this->repository);
        $run->markSucceeded();

        app()->call([(new SyncRepositoryIssues($run->id))->withFakeQueueInteractions(), 'handle']);

        Http::assertNothingSent();
    }

    /** @return array{SyncRun, SyncRepositoryIssues} */
    private function runJob(int $attempt = 1): array
    {
        $run = $this->activeRun($this->repository);
        $job = (new SyncRepositoryIssues($run->id))->withFakeQueueInteractions();
        $job->job->attempts = $attempt;

        app()->call([$job, 'handle']);

        return [$run->refresh(), $job];
    }
}
