<?php

namespace Tests\Support;

use App\Enums\ProcessStatus;
use App\Enums\SyncTrigger;
use App\Models\Repository;
use App\Models\SyncRun;
use Illuminate\Testing\TestResponse;

/**
 * Fixed data in the format GitHub uses. All values are made up.
 */
trait GithubFixtures
{
    protected const ISSUES_URL = 'https://api.github.com/repos/octo-dev/sandbox/issues*';

    protected const DELIVERY_ID = '11111111-2222-4333-8444-555555555555';

    protected function connectedRepository(): Repository
    {
        return Repository::create(['github_id' => 9001, 'full_name' => 'octo-dev/sandbox']);
    }

    protected function activeRun(Repository $repository): SyncRun
    {
        return $repository->syncRuns()->create([
            'active_repository_id' => $repository->id,
            'triggered_by' => SyncTrigger::Manual,
            'status' => ProcessStatus::Queued,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function githubIssue(int $number, array $overrides = []): array
    {
        return [
            'id' => 5000 + $number,
            'number' => $number,
            'title' => "Issue {$number}",
            'state' => 'open',
            'state_reason' => null,
            'user' => ['login' => 'octo-dev', 'url' => 'https://evil.example/user'],
            'body' => 'Private text that DevSync must not store.',
            'html_url' => 'https://evil.example/issue',
            'url' => 'https://evil.example/api',
            'created_at' => '2026-01-01T10:00:00Z',
            'updated_at' => '2026-01-02T10:00:00Z',
            'closed_at' => null,
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $issue
     * @return array<string, mixed>
     */
    protected function issuePayload(string $action, array $issue): array
    {
        return [
            'action' => $action,
            'issue' => $issue,
            'repository' => ['id' => 9001, 'full_name' => 'octo-dev/sandbox', 'url' => 'https://evil.example/repo'],
        ];
    }

    /**
     * Sends a webhook the way GitHub does: the signature covers the raw body.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string|null>  $headers
     */
    protected function sendWebhook(array $payload, array $headers = [], ?string $body = null): TestResponse
    {
        $signedBody = json_encode($payload);

        $headers = array_filter([
            'Content-Type' => 'application/json',
            'X-GitHub-Event' => 'issues',
            'X-GitHub-Delivery' => self::DELIVERY_ID,
            'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $signedBody, 'fake-secret-for-tests'),
            ...$headers,
        ], fn ($value) => $value !== null);

        return $this->call('POST', '/webhooks/github', server: $this->transformHeadersToServerVars($headers), content: $body ?? $signedBody);
    }
}
