<?php

namespace App\Jobs;

use App\Actions\ApplyIssue;
use App\Models\WebhookDelivery;
use App\Services\Github\IssueData;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessWebhookDelivery implements ShouldQueue
{
    use Queueable;

    private const INTERNAL_ERROR = 'Internal error. See storage/logs/laravel.log.';

    public int $tries = 4;

    public int $timeout = 60;

    public function __construct(public readonly int $deliveryId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(ApplyIssue $applyIssue): void
    {
        $delivery = WebhookDelivery::find($this->deliveryId);

        if ($delivery === null || $delivery->status->isFinished()) {
            return;
        }

        $delivery->markRunning($this->attempts());

        try {
            // The issue change and the "succeeded" status are saved together, so
            // a crash in between cannot leave them contradicting each other.
            DB::transaction(function () use ($delivery, $applyIssue) {
                $issue = IssueData::fromGithub($delivery->issue_data);

                $outcome = match ($delivery->action) {
                    'deleted', 'transferred' => $applyIssue->remove($delivery->repository, $issue->githubId),
                    default => $applyIssue->apply($delivery->repository, $issue),
                };

                $delivery->markSucceeded(['outcome' => $outcome, 'issue_data' => null]);
            }, attempts: 3);
        } catch (Throwable $e) {
            if ($this->attempts() < $this->tries) {
                // The rollback also undid the model's changes in the database.
                $delivery->refresh()->markRetrying(self::INTERNAL_ERROR, $this->backoff()[$this->attempts() - 1]);
            }

            // Laravel logs the exception and applies the backoff.
            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        $delivery = WebhookDelivery::find($this->deliveryId);

        if ($delivery !== null && ! $delivery->status->isFinished()) {
            $delivery->markFailed(self::INTERNAL_ERROR);
        }
    }
}
