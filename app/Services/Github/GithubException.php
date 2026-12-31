<?php

namespace App\Services\Github;

use RuntimeException;

/**
 * Deliberately has no "previous" exception: Laravel's HTTP exceptions include
 * part of the response body, and failed jobs store the full exception text.
 */
class GithubException extends RuntimeException
{
    public function __construct(
        public readonly GithubError $error,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($error->message());
    }
}
