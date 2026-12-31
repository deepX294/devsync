<?php

namespace App\Http\Controllers;

use App\Enums\ProcessStatus;
use App\Jobs\ProcessWebhookDelivery;
use App\Models\Repository;
use App\Services\Github\GithubException;
use App\Services\Github\IssueData;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Only checks and stores the event. GitHub gives up after 10 seconds, so the
 * actual work happens in a queue job.
 */
class GithubWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        $event = $request->header('X-GitHub-Event');
        $deliveryId = $request->header('X-GitHub-Delivery');

        $validator = Validator::make(compact('payload', 'event', 'deliveryId'), [
            'deliveryId' => ['required', 'uuid'],
            'event' => ['required', 'string', 'regex:/^[a-z_]{1,50}$/'],
            'payload' => ['required', 'array'],
            'payload.action' => ['nullable', 'string', 'regex:/^[a-z_]{1,50}$/'],
            'payload.repository.id' => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Unsupported payload. Use content type application/json.'], 422);
        }

        // Matched by ID against repositories we already know. Names and URLs in
        // the payload are never used to decide what to fetch or update.
        $repository = Repository::query()
            ->where('is_demo', false)
            ->where('github_id', $payload['repository']['id'] ?? null)
            ->first();

        if ($repository === null) {
            return response()->json(['message' => 'Ignored: repository is not connected.'], 202);
        }

        $isIssueEvent = $event === 'issues';

        try {
            $issue = $isIssueEvent ? IssueData::fromGithub($payload['issue'] ?? null) : null;
        } catch (GithubException) {
            return response()->json(['message' => 'Malformed issue data.'], 422);
        }

        try {
            // The delivery and its job are stored together or not at all. If this
            // fails, GitHub gets an error and shows the delivery as failed.
            DB::transaction(function () use ($repository, $deliveryId, $event, $payload, $issue) {
                $delivery = $repository->webhookDeliveries()->create([
                    'delivery_id' => $deliveryId,
                    'event' => $event,
                    'action' => $payload['action'] ?? null,
                    'issue_number' => $issue?->number,
                    'issue_data' => $issue ? IssueData::onlyNeededFields($payload['issue']) : null,
                    'status' => $issue ? ProcessStatus::Queued : ProcessStatus::Ignored,
                    'finished_at' => $issue ? null : now(),
                ]);

                if ($issue) {
                    ProcessWebhookDelivery::dispatch($delivery->id);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Success on purpose: the event is already stored.
            return response()->json(['message' => 'Already received.']);
        }

        return response()->json(['message' => $isIssueEvent ? 'Queued.' : 'Ignored: only issue events are used.'], 202);
    }
}
