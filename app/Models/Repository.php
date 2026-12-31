<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['github_id', 'full_name', 'is_demo', 'last_synced_at'])]
class Repository extends Model
{
    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * The live repository named in the configuration, if it has been connected.
     */
    public static function live(): ?self
    {
        $name = config('services.github.repository');

        return $name
            ? self::query()->where('is_demo', false)->where('full_name', $name)->latest('id')->first()
            : null;
    }

    /**
     * What the dashboard shows: the live repository, or demo data if seeded.
     */
    public static function current(): ?self
    {
        return self::live() ?? self::query()->where('is_demo', true)->first();
    }

    /** @return HasMany<Issue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /** @return HasMany<SyncRun, $this> */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function webhookDeliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}
