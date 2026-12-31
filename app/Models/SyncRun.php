<?php

namespace App\Models;

use App\Enums\ProcessStatus;
use App\Enums\SyncTrigger;
use App\Models\Concerns\TracksProcessing;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'active_repository_id', 'triggered_by', 'status', 'attempts', 'issues_seen', 'issues_created',
    'issues_updated', 'issues_removed', 'error_message', 'retry_at', 'finished_at',
])]
class SyncRun extends Model
{
    use TracksProcessing {
        finish as private finishProcessing;
    }

    protected function casts(): array
    {
        return [
            'triggered_by' => SyncTrigger::class,
            'status' => ProcessStatus::class,
            'retry_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Repository, $this> */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * Finishing a run also frees the repository for the next one.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function finish(ProcessStatus $status, array $attributes): void
    {
        $this->finishProcessing($status, ['active_repository_id' => null, ...$attributes]);
    }
}
