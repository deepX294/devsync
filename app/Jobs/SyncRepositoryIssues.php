<?php

namespace App\Jobs;

use App\Actions\RunSync;
use App\Models\SyncRun;
use App\Services\Github\GithubException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncRepositoryIssues implements ShouldQueue
{
    use Queueable;

    private const INTERNAL_ERROR = 'Internal error. See storage/logs/laravel.log.';

    public int $tries = 5;

    /** Not enforced on Windows (no pcntl), where the HTTP timeouts are the limit. */
    public int $timeout = 600;

    public function __construct(public readonly int $syncRunId) {}

    /**
     * Seconds to wait after the first, second, third and fourth failure.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 300, 900];
    }

    public function handle(RunSync $sync): void
    {
        $run = SyncRun::find($this->syncRunId);

        if ($run === null || $run->status->isFinished()) {
            return;
        }

        $run->markRunning($this->attempts());

        try {
            $sync->run($run);
        } catch (GithubException $e) {
            if (! $e->error->isRetryable() || $this->attempts() >= $this->tries) {
                $run->markFailed($e->getMessage());
                $this->fail($e);

                return;
            }

            // When GitHub says how long to wait, that replaces our own backoff.
            $delay = $e->retryAfterSeconds ?? $this->backoff()[$this->attempts() - 1];

            $run->markRetrying($e->getMessage(), $delay);
            $this->release($delay);
        } catch (Throwable $e) {
            if ($this->attempts() < $this->tries) {
                $run->refresh()->markRetrying(self::INTERNAL_ERROR, $this->backoff()[$this->attempts() - 1]);
            }

            // Laravel logs the exception and applies the backoff.
            throw $e;
        }
    }

    /**
     * Also called by Laravel for errors not handled above, such as a crash.
     */
    public function failed(?Throwable $e): void
    {
        $run = SyncRun::find($this->syncRunId);

        if ($run !== null && ! $run->status->isFinished()) {
            // Other exceptions can contain SQL or paths, so only the log has them.
            $run->markFailed($e instanceof GithubException
                ? $e->getMessage()
                : self::INTERNAL_ERROR);
        }
    }
}
