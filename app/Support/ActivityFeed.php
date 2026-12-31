<?php

namespace App\Support;

use App\Enums\ProcessStatus;
use App\Models\Repository;
use App\Models\SyncRun;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Sync runs and webhook deliveries in one list, newest first.
 */
class ActivityFeed
{
    /**
     * @return LengthAwarePaginator<int, SyncRun|WebhookDelivery>
     */
    public function paginate(Repository $repository, int $perPage, ?ProcessStatus $status = null): LengthAwarePaginator
    {
        $rows = fn (string $table, string $type) => DB::table($table)
            ->selectRaw('? as type, id, created_at', [$type])
            ->where('repository_id', $repository->id)
            ->when($status, fn ($query) => $query->where('status', $status));

        $page = DB::query()
            ->fromSub($rows('sync_runs', 'sync')->unionAll($rows('webhook_deliveries', 'webhook')), 'activity')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Load the full models for this page with one query per table.
        $ids = $page->getCollection()->groupBy('type')->map->pluck('id');
        $syncs = SyncRun::query()->findMany($ids->get('sync', []))->keyBy('id');
        $webhooks = WebhookDelivery::query()->findMany($ids->get('webhook', []))->keyBy('id');

        return $page->setCollection($page->getCollection()->map(
            fn ($row) => $row->type === 'sync' ? $syncs[$row->id] : $webhooks[$row->id],
        ));
    }
}
