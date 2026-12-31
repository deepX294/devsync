<?php

namespace Tests\Feature\Webhooks;

use App\Enums\ProcessStatus;
use App\Jobs\ProcessWebhookDelivery;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GithubFixtures;
use Tests\TestCase;

class ReceiveWebhookTest extends TestCase
{
    use GithubFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->connectedRepository();
    }

    public function test_the_signature_check_matches_githubs_documented_example(): void
    {
        // Published at docs.github.com, "Validating webhook deliveries". It shows
        // that this follows GitHub's algorithm, not just our own test helper.
        config(['services.github.webhook_secret' => "It's a Secret to Everybody"]);

        $this->sendWebhook([], [
            'X-Hub-Signature-256' => 'sha256=757107ea0eb2509fc211221cce984b8a37570b6d7586c22c46f4379c8b043e17',
        ], body: 'Hello, World!')->assertUnprocessable();
    }

    public function test_a_valid_webhook_is_stored_and_queued_but_not_processed_yet(): void
    {
        $this->sendWebhook($this->issuePayload('opened', $this->githubIssue(7)))->assertAccepted();

        $delivery = WebhookDelivery::sole();
        $this->assertSame(self::DELIVERY_ID, $delivery->delivery_id);
        $this->assertSame([ProcessStatus::Queued, 'opened', 7], [$delivery->status, $delivery->action, $delivery->issue_number]);
        $this->assertDatabaseEmpty('issues');
        Queue::assertPushed(ProcessWebhookDelivery::class, 1);
    }

    public function test_only_the_needed_fields_are_stored(): void
    {
        $this->sendWebhook($this->issuePayload('opened', $this->githubIssue(7)));

        $stored = json_encode(DB::table('webhook_deliveries')->sole());
        $this->assertStringNotContainsString('Private text', $stored);
        $this->assertStringNotContainsString('evil.example', $stored);
    }

    #[DataProvider('invalidSignatures')]
    public function test_invalid_signatures_are_rejected(?string $signature): void
    {
        $this->sendWebhook($this->issuePayload('opened', $this->githubIssue(7)), ['X-Hub-Signature-256' => $signature])
            ->assertUnauthorized();

        $this->assertDatabaseEmpty('webhook_deliveries');
        Queue::assertNothingPushed();
    }

    public static function invalidSignatures(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'wrong' => ['sha256='.str_repeat('0', 64)],
            'old SHA-1 format' => ['sha1='.str_repeat('0', 40)],
        ];
    }

    public function test_a_changed_body_is_rejected(): void
    {
        $payload = $this->issuePayload('opened', $this->githubIssue(7));

        // One extra space: the same JSON, but not the bytes that were signed.
        $this->sendWebhook($payload, body: json_encode($payload).' ')->assertUnauthorized();

        $this->assertDatabaseEmpty('webhook_deliveries');
    }

    public function test_all_webhooks_are_rejected_when_no_secret_is_configured(): void
    {
        config(['services.github.webhook_secret' => '']);
        $payload = $this->issuePayload('opened', $this->githubIssue(7));

        $this->sendWebhook($payload, [
            'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', json_encode($payload), ''),
        ])->assertServiceUnavailable();
    }

    public function test_the_same_delivery_is_processed_only_once(): void
    {
        $payload = $this->issuePayload('opened', $this->githubIssue(7));

        $this->sendWebhook($payload)->assertAccepted();
        $this->sendWebhook($payload)->assertOk();

        $this->assertDatabaseCount('webhook_deliveries', 1);
        Queue::assertPushed(ProcessWebhookDelivery::class, 1);
    }

    public function test_other_events_are_recorded_but_not_queued(): void
    {
        $this->sendWebhook(['repository' => ['id' => 9001]], ['X-GitHub-Event' => 'ping'])->assertAccepted();

        $this->assertSame(ProcessStatus::Ignored, WebhookDelivery::sole()->status);
        Queue::assertNothingPushed();
    }

    public function test_events_for_other_repositories_are_ignored(): void
    {
        $payload = $this->issuePayload('opened', $this->githubIssue(7));
        $payload['repository']['id'] = 1234;

        $this->sendWebhook($payload)->assertAccepted();
        $this->sendWebhook(['action' => 'opened'])->assertAccepted();

        $this->assertDatabaseEmpty('webhook_deliveries');
    }

    public function test_malformed_payloads_are_rejected(): void
    {
        $this->sendWebhook($this->issuePayload('opened', ['id' => 'abc']))->assertUnprocessable();
        $this->sendWebhook($this->issuePayload('opened', $this->githubIssue(7)), ['X-GitHub-Delivery' => 'not-a-uuid'])->assertUnprocessable();

        $this->assertDatabaseEmpty('webhook_deliveries');
    }
}
