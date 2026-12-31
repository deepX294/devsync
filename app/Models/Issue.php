<?php

namespace App\Models;

use App\Enums\IssueStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'github_id', 'number', 'title', 'status', 'author',
    'github_created_at', 'github_updated_at', 'closed_at', 'removed_at',
])]
class Issue extends Model
{
    protected function casts(): array
    {
        return [
            'status' => IssueStatus::class,
            'github_created_at' => 'immutable_datetime',
            'github_updated_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Repository, $this> */
    public function repository(): BelongsTo
    {
        return $this->belongsTo(Repository::class);
    }

    /**
     * Issues that still exist on GitHub.
     *
     * @param  Builder<self>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /**
     * Matches part of a title, or an issue number such as "12" or "#12".
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $query->where(function (Builder $query) use ($term) {
            // Escape LIKE wildcards so that "100%" searches for a percent sign.
            $query->where('title', 'like', '%'.addcslashes($term, '%_\\').'%');

            if (preg_match('/^#?(\d{1,9})$/', $term, $matches)) {
                $query->orWhere('number', (int) $matches[1]);
            }
        });
    }
}
