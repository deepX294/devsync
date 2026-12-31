<?php

namespace App\Http\Controllers;

use App\Enums\ProcessStatus;
use App\Jobs\ProcessWebhookDelivery;
use App\Models\Repository;
use App\Models\WebhookDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class WebhookRetryController extends Controller
{
    public function __invoke(WebhookDelivery $delivery): RedirectResponse
    {
        abort_unless($delivery->repository_id === Repository::live()?->id, 404);

        $queued = DB::transaction(function () use ($delivery) {
            // Checking and changing the status in one UPDATE means a double
            // click, or two open tabs, can only queue the job once.
            $changed = WebhookDelivery::query()
                ->whereKey($delivery->id)
                ->where('status', ProcessStatus::Failed)
                ->update(['status' => ProcessStatus::Queued, 'finished_at' => null, 'attempts' => 0]);

            if ($changed === 1) {
                ProcessWebhookDelivery::dispatch($delivery->id);
            }

            return $changed === 1;
        });

        return $queued
            ? back()->with('status', 'Webhook queued again.')
            : back()->with('error', 'Only failed webhooks can be retried.');
    }
}
