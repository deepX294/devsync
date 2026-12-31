<?php

namespace App\Services\Github;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class GithubClient
{
    public const PER_PAGE = 100;

    /** Keeps the slowest possible sync (50 x 10s) inside the 600s job timeout. */
    public const MAX_PAGES = 50;

    /**
     * @return array{id: int, full_name: string}
     */
    public function repository(string $fullName): array
    {
        $body = $this->get($this->path($fullName))->json();

        if (! is_int($body['id'] ?? null) || ! is_string($body['full_name'] ?? null)) {
            throw new GithubException(GithubError::Malformed);
        }

        return ['id' => $body['id'], 'full_name' => $body['full_name']];
    }

    /**
     * Yields one page of issues at a time, so a large repository is never held
     * in memory at once.
     *
     * @return Generator<int, list<IssueData>>
     */
    public function issues(string $fullName): Generator
    {
        $path = $this->path($fullName).'/issues';

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $response = $this->get($path, [
                'state' => 'all',
                // Oldest first: issues opened during the sync land on the last
                // page instead of shifting the pages that were already read.
                'sort' => 'created',
                'direction' => 'asc',
                'per_page' => self::PER_PAGE,
                'page' => $page,
            ]);

            $items = $response->json();

            if (! is_array($items) || ! array_is_list($items)) {
                throw new GithubException(GithubError::Malformed);
            }

            // GitHub treats pull requests as issues and marks them with this key.
            $issues = array_filter($items, fn ($item) => ! is_array($item) || ! isset($item['pull_request']));

            yield array_map(IssueData::fromGithub(...), array_values($issues));

            // The Link header only tells us that another page exists. The URL in
            // it is not followed: requests always go to the configured host.
            if (! str_contains($response->header('Link'), 'rel="next"')) {
                return;
            }

            if ($response->header('X-RateLimit-Remaining') === '0') {
                throw $this->rateLimited($response);
            }
        }

        // Stopping silently here would make the remaining issues look deleted.
        throw new GithubException(GithubError::TooManyIssues);
    }

    private function path(string $fullName): string
    {
        if (! preg_match('#^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$#', $fullName)) {
            throw new GithubException(GithubError::NotConfigured);
        }

        return '/repos/'.$fullName;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function get(string $path, array $query = []): Response
    {
        $token = config('services.github.token');

        try {
            $response = Http::baseUrl(config('services.github.api_url'))
                ->when($token, fn ($http) => $http->withToken($token))
                ->accept('application/vnd.github+json')
                ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28'])
                ->withUserAgent('DevSync')
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(10)
                ->get($path, $query);
        } catch (ConnectionException) {
            throw new GithubException(GithubError::Unreachable);
        }

        if ($response->successful()) {
            return $response;
        }

        if ($this->isRateLimited($response)) {
            throw $this->rateLimited($response);
        }

        throw new GithubException(match (true) {
            $response->redirect() => GithubError::Moved,
            $response->status() === 401 => GithubError::Unauthorized,
            $response->status() === 403 => GithubError::Forbidden,
            $response->status() === 404 => GithubError::NotFound,
            $response->serverError() => GithubError::ServerError,
            default => GithubError::Unexpected,
        });
    }

    /**
     * GitHub uses 403 both for "not allowed" and for "slow down".
     */
    private function isRateLimited(Response $response): bool
    {
        return $response->status() === 429 || ($response->status() === 403 && (
            $response->header('X-RateLimit-Remaining') === '0'
            || $response->header('Retry-After') !== ''
            || str_contains(strtolower($response->body()), 'rate limit')
        ));
    }

    private function rateLimited(Response $response): GithubException
    {
        $retryAfter = $response->header('Retry-After');
        $resetAt = $response->header('X-RateLimit-Reset');

        $seconds = match (true) {
            ctype_digit($retryAfter) => (int) $retryAfter,
            ctype_digit($resetAt) => (int) $resetAt - now()->getTimestamp() + 1,
            default => 60,
        };

        // GitHub's limit resets hourly, so never trust a wait longer than that.
        return new GithubException(GithubError::RateLimited, max(1, min($seconds, 3600)));
    }
}
