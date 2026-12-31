<?php

namespace Database\Seeders;

use App\Enums\IssueChange;
use App\Enums\IssueStatus;
use App\Enums\ProcessStatus;
use App\Enums\SyncTrigger;
use App\Models\Repository;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Made-up data for looking at the UI without a GitHub repository. It is stored
 * under a repository marked is_demo, and the UI labels it as demo data.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            // Replaces earlier demo data. Live repositories are not touched.
            Repository::query()->where('is_demo', true)->delete();

            $repository = Repository::create([
                'full_name' => 'demo/sample-project',
                'is_demo' => true,
                'last_synced_at' => now()->subMinutes(12),
            ]);

            $issues = [
                ['Login form loses the email after a failed attempt', IssueStatus::Completed],
                ['Add CSV export for reports', IssueStatus::Open],
                ['Dark mode colors fail the contrast check', IssueStatus::Completed],
                ['Support Internet Explorer 11', IssueStatus::NotPlanned],
                ['Search returns no result for "100%"', IssueStatus::Open],
                ['Search does not find percent signs', IssueStatus::Duplicate],
                ['Document the backup process', IssueStatus::Open],
                ['Timezone is wrong in the weekly email', IssueStatus::Open],
            ];

            foreach ($issues as $index => [$title, $status]) {
                $createdAt = now()->subDays(30 - $index * 3);

                $repository->issues()->create([
                    'github_id' => $index + 1,
                    'number' => $index + 1,
                    'title' => $title,
                    'status' => $status,
                    'author' => $index % 2 ? 'demo-user' : 'demo-maintainer',
                    'github_created_at' => $createdAt,
                    'github_updated_at' => $createdAt->copy()->addDays(2),
                    'closed_at' => $status === IssueStatus::Open ? null : $createdAt->copy()->addDays(2),
                ]);
            }

            $this->syncRun($repository, 180, SyncTrigger::Connected, ['issues_seen' => 7, 'issues_created' => 7]);
            $this->syncRun($repository, 60, SyncTrigger::Scheduled, [
                'status' => ProcessStatus::Failed,
                'attempts' => 5,
                'error_message' => 'GitHub did not respond in time.',
            ]);
            $this->syncRun($repository, 12, SyncTrigger::Manual, ['issues_seen' => 8, 'issues_updated' => 1]);

            foreach ([[8, 'opened', IssueChange::Created, 40], [3, 'closed', IssueChange::Updated, 25]] as [$number, $action, $outcome, $minutes]) {
                $repository->webhookDeliveries()->make([
                    'delivery_id' => (string) Str::uuid(),
                    'event' => 'issues',
                    'action' => $action,
                    'issue_number' => $number,
                    'status' => ProcessStatus::Succeeded,
                    'outcome' => $outcome,
                    'attempts' => 1,
                    'finished_at' => now()->subMinutes($minutes),
                ])->forceFill(['created_at' => now()->subMinutes($minutes)])->save();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function syncRun(Repository $repository, int $minutesAgo, SyncTrigger $trigger, array $attributes): void
    {
        $repository->syncRuns()->make([
            'triggered_by' => $trigger,
            'status' => ProcessStatus::Succeeded,
            'attempts' => 1,
            'finished_at' => now()->subMinutes($minutesAgo),
            ...$attributes,
        ])->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();
    }
}
