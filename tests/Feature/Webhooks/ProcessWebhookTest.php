<?php

namespace Tests\Feature\Webhooks;

use App\Actions\ApplyIssue;
use App\Enums\IssueChange;
use App\Enums\IssueStatus;
use App\Enums\ProcessStatus;
use App\Jobs\ProcessWebhookDelivery;
use App\Models\Issue;
use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\GithubFixtures;
use Tests\TestCase;

/**
 * Uses the real database queue and worker, so storing, picking up and finishing
 * a job are all covered.
 */
class ProcessWebhookTest extends TestCase
{
    use GithubFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        $this->connectedRepository();
    }

    public function test_issue_events_update_the_local_copy(): void
    {
        $this->receive('opened', $this->githubIssue(7));
        $this->assertSame(IssueStatus::Open, Issue::sole()->status);

        $delivery = $this->receive('closed', $this->githubIssue(7, [
            'state' => 'closed', 'state_reason' => 'completed',
            'updated_at' => '2026-01-03T10:00:00Z', 'closed_at' => '2026-01-03T10:00:00Z',
        ]));

        $this->assertSame(IssueStatus::Completed, Issue::sole()->status);
        $this->assertSame([ProcessStatus::Succeeded, IssueChange::Updated, 1], [$delivery->status, $delivery->outcome, $delivery->attempts]);
        $this->assertNull($delivery->issue_data);
        $this->assertDatabaseEmpty('jobs');
    }

    public function test_events_that_arrive_late_do_not_overwrite_newer_data(): void
    {
        $this->receive('edited', $this->githubIssue(7, ['title' => 'Newer', 'updated_at' => '2026-01-09T10:00:00Z']));
        $delivery = $this->receive('opened', $this->githubIssue(7, ['title' => 'Older']));

        $this->assertSame('Newer', Issue::sole()->title);
        $this->assertSame(IssueChange::Outdated, $delivery->outcome);
    }

    public function test_deleted_issues_are_hidden_and_stay_hidden(): void
    {
        $this->receive('opened', $this->githubIssue(7));
        $this->receive('deleted', $this->githubIssue(7));
        $this->receive('edited', $this->githubIssue(7, ['updated_at' => '2026-01-09T10:00:00Z']));

        $this->assertSame(0, Issue::query()->listed()->count());
    }

    public function test_a_failing_job_is_retried_a_limited_number_of_times(): void
    {
        $this->mock(ApplyIssue::class)->shouldReceive('apply')->times(4)->andThrow(new RuntimeException('internal detail'));

        $delivery = $this->receive('opened', $this->githubIssue(7));
        $this->assertSame([ProcessStatus::Retrying, 1], [$delivery->status, $delivery->attempts]);

        // The job waits for its backoff: working the queue now does nothing.
        $this->work();
        $this->assertSame(1, $delivery->refresh()->attempts);

        foreach ([11, 61, 301] as $seconds) {
            $this->travel($seconds)->seconds();
            $this->work();
        }

        $delivery->refresh();
        $this->assertSame([ProcessStatus::Failed, 4], [$delivery->status, $delivery->attempts]);
        $this->assertStringNotContainsString('internal detail', $delivery->error_message);
        $this->assertDatabaseEmpty('jobs');
        $this->assertDatabaseCount('failed_jobs', 1);
    }

    public function test_a_failed_webhook_can_be_retried_from_the_ui(): void
    {
        $this->mock(ApplyIssue::class)->shouldReceive('apply')->andThrow(new RuntimeException);
        $delivery = $this->receive('opened', $this->githubIssue(7));
        foreach ([11, 61, 301] as $seconds) {
            $this->travel($seconds)->seconds();
            $this->work();
        }
        $this->assertSame(ProcessStatus::Failed, $delivery->refresh()->status);

        // The cause is fixed, and the user clicks Retry.
        $this->app->forgetInstance(ApplyIssue::class);
        $this->app->offsetUnset(ApplyIssue::class);
        $this->actingAs(User::factory()->create())->post("/webhook-deliveries/{$delivery->id}/retry")->assertSessionHas('status');
        $this->work();

        $this->assertSame(ProcessStatus::Succeeded, $delivery->refresh()->status);
        $this->assertNull($delivery->error_message);
        $this->assertSame(7, Issue::sole()->number);
    }

    public function test_clicking_retry_twice_queues_one_job(): void
    {
        Queue::fake();
        $this->sendWebhook($this->issuePayload('opened', $this->githubIssue(7)));
        $delivery = WebhookDelivery::sole();
        $delivery->markFailed('Internal error.');
        Queue::fake();
        $this->actingAs(User::factory()->create());

        $this->post("/webhook-deliveries/{$delivery->id}/retry")->assertSessionHas('status');
        $this->post("/webhook-deliveries/{$delivery->id}/retry")->assertSessionHas('error');

        Queue::assertPushed(ProcessWebhookDelivery::class, 1);
    }

    private function receive(string $action, array $issue): WebhookDelivery
    {
        $deliveryId = (string) Str::uuid();

        $this->sendWebhook($this->issuePayload($action, $issue), ['X-GitHub-Delivery' => $deliveryId])->assertAccepted();
        $this->work();

        return WebhookDelivery::firstWhere('delivery_id', $deliveryId);
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0])->run();
    }
}
