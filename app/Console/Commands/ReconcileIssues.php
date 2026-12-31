<?php

namespace App\Console\Commands;

use App\Actions\StartSync;
use App\Enums\SyncTrigger;
use App\Models\Repository;
use Illuminate\Console\Command;

class ReconcileIssues extends Command
{
    protected $signature = 'github:reconcile';

    protected $description = 'Queue a full sync to pick up changes whose webhook never arrived';

    public function handle(StartSync $startSync): int
    {
        $repository = Repository::live();

        if ($repository === null) {
            $this->warn('No repository is connected.');

            return self::SUCCESS;
        }

        $run = $startSync->start($repository, SyncTrigger::Scheduled);

        $this->info($run ? 'Sync queued.' : 'Skipped: a sync is already in progress.');

        return self::SUCCESS;
    }
}
