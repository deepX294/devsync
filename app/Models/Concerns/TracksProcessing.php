<?php

namespace App\Models\Concerns;

use App\Enums\ProcessStatus;

/**
 * Status changes shared by SyncRun and WebhookDelivery.
 */
trait TracksProcessing
{
    public function markRunning(int $attempt): void
    {
        $this->update([
            'status' => ProcessStatus::Running,
            'attempts' => $attempt,
            'retry_at' => null,
        ]);
    }

    /**
     * @param  string  $message  Shown in the UI, so it must never contain secrets.
     */
    public function markRetrying(string $message, int $delaySeconds): void
    {
        $this->update([
            'status' => ProcessStatus::Retrying,
            'error_message' => $message,
            'retry_at' => now()->addSeconds($delaySeconds),
        ]);
    }

    /**
     * @param  string  $message  Shown in the UI, so it must never contain secrets.
     */
    public function markFailed(string $message): void
    {
        $this->finish(ProcessStatus::Failed, ['error_message' => $message]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function markSucceeded(array $attributes = []): void
    {
        $this->finish(ProcessStatus::Succeeded, ['error_message' => null, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function finish(ProcessStatus $status, array $attributes): void
    {
        $this->update([
            'status' => $status,
            'retry_at' => null,
            'finished_at' => now(),
            ...$attributes,
        ]);
    }
}
