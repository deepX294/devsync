<?php

namespace Tests\Feature\Sync;

use App\Enums\ProcessStatus;
use App\Enums\SyncTrigger;
use App\Jobs\SyncRepositoryIssues;
use App\Models\Repository;
use App\Models\SyncRun;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\GithubFixtures;
use Tests\TestCase;

class StartSyncTest extends TestCase
{
    use GithubFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->actingAs(User::factory()->create());
    }

    public function test_connecting_stores_the_configured_repository_and_starts_a_sync(): void
    {
        Http::fake(['https://api.github.com/repos/octo-dev/sandbox' => Http::response(['id' => 9001, 'full_name' => 'octo-dev/sandbox'])]);

        // A name sent with the form is ignored.
        $this->post('/repository', ['full_name' => 'someone/else'])->assertRedirect('/dashboard');
        $this->post('/repository')->assertRedirect('/dashboard');

        $this->assertSame('octo-dev/sandbox', Repository::sole()->full_name);
        $this->assertSame(SyncTrigger::Connected, SyncRun::sole()->triggered_by);
        Queue::assertPushed(SyncRepositoryIssues::class, 1);
    }

    public function test_connecting_shows_why_it_failed(): void
    {
        Http::fake(['*' => Http::response([], 401)]);

        $this->post('/repository')->assertSessionHas('error');

        $this->assertDatabaseEmpty('repositories');
    }

    public function test_only_one_sync_can_be_active(): void
    {
        $this->connectedRepository();

        $this->post('/sync')->assertSessionHas('status');
        $this->post('/sync')->assertSessionHas('error');
        $this->artisan('github:reconcile')->expectsOutputToContain('Skipped')->assertSuccessful();

        $this->assertDatabaseCount('sync_runs', 1);
        Queue::assertPushed(SyncRepositoryIssues::class, 1);
    }

    public function test_a_new_sync_can_start_after_the_last_one_finished(): void
    {
        $this->activeRun($this->connectedRepository())->markSucceeded();

        $this->post('/sync')->assertSessionHas('status');

        Queue::assertPushed(SyncRepositoryIssues::class, 1);
    }

    public function test_an_abandoned_sync_does_not_block_new_ones_forever(): void
    {
        $abandoned = $this->activeRun($this->connectedRepository());

        $this->travel(3)->hours();
        $this->post('/sync')->assertSessionHas('status');

        $this->assertSame(ProcessStatus::Failed, $abandoned->refresh()->status);
    }

    public function test_reconciliation_is_scheduled_and_queues_a_sync(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'github:reconcile'));

        $this->assertSame('*/15 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);

        $this->connectedRepository();
        $this->artisan('github:reconcile')->assertSuccessful();

        $this->assertSame(SyncTrigger::Scheduled, SyncRun::sole()->triggered_by);
    }

    public function test_reconciliation_does_nothing_without_a_live_repository(): void
    {
        $this->seed(DemoSeeder::class);

        $this->artisan('github:reconcile')->assertSuccessful();
        $this->post('/sync')->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_a_failed_sync_can_be_retried_but_a_successful_one_cannot(): void
    {
        $repository = $this->connectedRepository();
        $failed = $this->activeRun($repository);
        $failed->markFailed('GitHub had a server error.');
        $succeeded = $this->activeRun($repository);
        $succeeded->markSucceeded();

        $this->post("/sync-runs/{$succeeded->id}/retry")->assertConflict();
        $this->post("/sync-runs/{$failed->id}/retry")->assertSessionHas('status');

        $this->assertSame(ProcessStatus::Failed, $failed->refresh()->status);
        $this->assertSame(SyncTrigger::Retry, SyncRun::latest('id')->first()->triggered_by);
        Queue::assertPushed(SyncRepositoryIssues::class, 1);
    }

    public function test_the_sync_button_is_rate_limited(): void
    {
        $this->connectedRepository();

        for ($i = 0; $i < 10; $i++) {
            $this->post('/sync')->assertRedirect();
        }

        $this->post('/sync')->assertTooManyRequests();
    }
}
