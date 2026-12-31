<?php

namespace App\Services\Github;

enum GithubError
{
    case NotConfigured;
    case Unauthorized;
    case Forbidden;
    case NotFound;
    case Moved;
    case RateLimited;
    case Unreachable;
    case ServerError;
    case Unexpected;
    case Malformed;
    case TooManyIssues;

    /**
     * Only temporary problems are worth retrying. A bad token stays bad.
     */
    public function isRetryable(): bool
    {
        return in_array($this, [self::RateLimited, self::Unreachable, self::ServerError], true);
    }

    /**
     * Fixed texts, so tokens and response bodies can never reach the log or UI.
     */
    public function message(): string
    {
        return match ($this) {
            self::NotConfigured => 'Set DEVSYNC_GITHUB_REPOSITORY to owner/name in the .env file.',
            self::Unauthorized => 'GitHub rejected the token (401). It may be wrong or expired.',
            self::Forbidden => 'The token is not allowed to read this repository (403).',
            self::NotFound => 'Repository not found, or the token cannot see it (404).',
            self::Moved => 'The repository was renamed or moved. Update DEVSYNC_GITHUB_REPOSITORY and connect again.',
            self::RateLimited => 'GitHub API rate limit reached.',
            self::Unreachable => 'GitHub did not respond in time.',
            self::ServerError => 'GitHub had a server error.',
            self::Unexpected => 'GitHub returned an unexpected status code.',
            self::Malformed => 'GitHub returned data in an unexpected format.',
            self::TooManyIssues => 'The repository has more issues than DevSync can sync.',
        };
    }
}
