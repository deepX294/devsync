<?php

namespace App\Models;

use App\Enums\IssueChange;
use App\Enums\ProcessStatus;
use App\Models\Concerns\TracksProcessing;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'delivery_id', 'event', 'action', 'issue_number', 'issue_data', 'status',
    'outcome', 'attempts', 'error_message', 'retry_at', 'finished_at',
])]
class WebhookDelivery extends Model
{
    use TracksProcessing;

    protected function casts(): array
    {
        return [
            'issue_data' => 'array',
            'status' => ProcessStatus::class,
            'outcome' => IssueChange::class,
            'retry_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Repository, $this> */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }
}
