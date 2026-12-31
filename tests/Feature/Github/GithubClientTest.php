<?php

namespace Tests\Feature\Github;

use App\Services\Github\GithubClient;
use App\Services\Github\GithubError;
use App\Services\Github\GithubException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GithubFixtures;
use Tests\TestCase;

class GithubClientTest extends TestCase
{
    use GithubFixtures;

    public function test_it_reads_every_page_from_the_configured_host_only(): void
    {
        Http::fake([
            self::ISSUES_URL => Http::sequence()
                ->push([$this->githubIssue(1)], 200, ['Link' => '<https://evil.example/steal?page=2>; rel="next"'])
                ->push([$this->githubIssue(2)]),
        ]);

        $this->assertSame([1, 2], $this->issueNumbers());

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request['page'] === 2
            && $request['state'] === 'all'
            && str_starts_with($request->url(), 'https://api.github.com/')
            && $request->hasHeader('Authorization', 'Bearer fake-token-for-tests'));
    }

    public function test_it_leaves_out_pull_requests(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([
            $this->githubIssue(1),
            $this->githubIssue(2, ['pull_request' => ['url' => 'https://api.github.com/x']]),
        ])]);

        $this->assertSame([1], $this->issueNumbers());
    }

    public function test_it_works_without_a_token_for_public_repositories(): void
    {
        config(['services.github.token' => null]);
        Http::fake([self::ISSUES_URL => Http::response([])]);

        $this->assertSame([], $this->issueNumbers());

        Http::assertSent(fn (Request $request) => ! $request->hasHeader('Authorization'));
    }

    #[DataProvider('errorResponses')]
    public function test_it_classifies_error_responses(int $status, array $headers, GithubError $error, bool $retryable): void
    {
        Http::fake([self::ISSUES_URL => Http::response(['message' => 'secret detail'], $status, $headers)]);

        $e = $this->captureError();

        $this->assertSame($error, $e->error);
        $this->assertSame($retryable, $e->error->isRetryable());
        // Failed jobs store the exception as text, so it must not leak anything.
        $this->assertStringNotContainsString('secret detail', (string) $e);
        $this->assertStringNotContainsString('fake-token', (string) $e);
    }

    public static function errorResponses(): array
    {
        return [
            '301 renamed' => [301, ['Location' => 'https://evil.example'], GithubError::Moved, false],
            '401' => [401, [], GithubError::Unauthorized, false],
            '403 no permission' => [403, ['X-RateLimit-Remaining' => '42'], GithubError::Forbidden, false],
            '403 rate limit' => [403, ['X-RateLimit-Remaining' => '0'], GithubError::RateLimited, true],
            '404' => [404, [], GithubError::NotFound, false],
            '422' => [422, [], GithubError::Unexpected, false],
            '429' => [429, [], GithubError::RateLimited, true],
            '500' => [500, [], GithubError::ServerError, true],
            '503' => [503, [], GithubError::ServerError, true],
        ];
    }

    public function test_a_timeout_is_retryable(): void
    {
        Http::fake([self::ISSUES_URL => Http::failedConnection('timed out with fake-token-for-tests')]);

        $e = $this->captureError();

        $this->assertSame(GithubError::Unreachable, $e->error);
        $this->assertTrue($e->error->isRetryable());
        $this->assertNull($e->getPrevious());
    }

    public function test_it_uses_the_waiting_time_github_asks_for(): void
    {
        $this->freezeSecond();

        Http::fake([self::ISSUES_URL => Http::sequence()
            ->push([], 429, ['Retry-After' => '75'])
            ->push([], 403, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) (now()->getTimestamp() + 200)])
            ->push([], 429)
            ->push([], 429, ['Retry-After' => '999999']),
        ]);

        $this->assertSame(75, $this->captureError()->retryAfterSeconds);
        $this->assertSame(201, $this->captureError()->retryAfterSeconds);
        $this->assertSame(60, $this->captureError()->retryAfterSeconds);
        $this->assertSame(3600, $this->captureError()->retryAfterSeconds);
    }

    public function test_it_stops_before_exceeding_the_rate_limit(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([$this->githubIssue(1)], 200, [
            'Link' => '<https://api.github.com/next>; rel="next"',
            'X-RateLimit-Remaining' => '0',
        ])]);

        $this->assertSame(GithubError::RateLimited, $this->captureError()->error);
        Http::assertSentCount(1);
    }

    #[DataProvider('malformedBodies')]
    public function test_it_rejects_malformed_responses(string $body): void
    {
        Http::fake([self::ISSUES_URL => Http::response($body)]);

        $this->assertSame(GithubError::Malformed, $this->captureError()->error);
    }

    public static function malformedBodies(): array
    {
        return [
            'not JSON' => ['<html>Maintenance</html>'],
            'empty' => [''],
            'object instead of list' => ['{"message":"hello"}'],
            'list of strings' => ['["issue"]'],
            'missing fields' => ['[{"id":1,"number":1}]'],
            'unknown state' => ['[{"id":1,"number":1,"title":"x","state":"weird","created_at":"2026-01-01","updated_at":"2026-01-01"}]'],
        ];
    }

    public function test_it_never_returns_a_silently_shortened_list(): void
    {
        Http::fake([self::ISSUES_URL => Http::response([], 200, ['Link' => '<https://api.github.com/next>; rel="next"'])]);

        $this->assertSame(GithubError::TooManyIssues, $this->captureError()->error);
        Http::assertSentCount(GithubClient::MAX_PAGES);
    }

    public function test_it_rejects_an_invalid_repository_name_without_a_request(): void
    {
        foreach (['', 'only-owner', 'a/b/c', 'a/b?x=1', '../user'] as $name) {
            try {
                (new GithubClient)->repository($name);
                $this->fail("Accepted '{$name}'");
            } catch (GithubException $e) {
                $this->assertSame(GithubError::NotConfigured, $e->error);
            }
        }

        Http::assertNothingSent();
    }

    /** @return list<int> */
    private function issueNumbers(): array
    {
        $numbers = [];

        foreach ((new GithubClient)->issues('octo-dev/sandbox') as $page) {
            foreach ($page as $issue) {
                $numbers[] = $issue->number;
            }
        }

        return $numbers;
    }

    private function captureError(): GithubException
    {
        try {
            $this->issueNumbers();
        } catch (GithubException $e) {
            return $e;
        }

        $this->fail('Expected a GithubException.');
    }
}
