<x-layouts.app title="Dashboard">
    <x-demo-notice :repository="$repository" />

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold wrap-anywhere">{{ $repository->full_name }}</h1>
            <p class="mt-1 text-muted">
                @if ($repository->last_synced_at)
                    Last synced <x-time :value="$repository->last_synced_at" />
                @else
                    Not synced yet
                @endif
            </p>
        </div>

        @unless ($repository->is_demo)
            <form method="POST" action="{{ route('sync.store') }}" x-data="{ busy: @js((bool) $activeRun) }" @submit="busy = true">
                @csrf
                <button class="button" :disabled="busy" @disabled($activeRun)>
                    <span x-show="!busy" @if ($activeRun) x-cloak @endif>Sync now</span>
                    <span x-show="busy" @unless ($activeRun) x-cloak @endunless>Syncing…</span>
                </button>
            </form>
        @endunless
    </div>

    @if ($activeRun && ! $repository->is_demo)
        <div x-data="syncWatcher(@js(route('sync.show')))" role="status" class="mt-6 rounded-md border border-line bg-raised px-4 py-3 text-sm">
            @if ($activeRun->status === App\Enums\ProcessStatus::Retrying)
                {{ $activeRun->error_message }} Next try <x-time :value="$activeRun->retry_at" />.
            @elseif ($activeRun->status === App\Enums\ProcessStatus::Queued && $activeRun->created_at->lt(now()->subMinute()))
                The sync is still waiting. Check that <code>php artisan queue:work</code> is running.
            @else
                Sync in progress. This page updates when it finishes.
            @endif
            <span x-show="unreachable" x-cloak class="text-danger">Cannot reach DevSync right now.</span>
        </div>
    @endif

    @if ($repository->is_demo)
        <x-empty-state title="Connect your own repository" class="mt-6">
            <p>Live data replaces the demo as soon as a repository is connected.</p>
            <x-connect-form :configured="$configured" />
        </x-empty-state>
    @endif

    <dl class="mt-8 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line sm:grid-cols-5">
        @foreach ([
            ['Open issues', $open, 'text-good'],
            ['Closed issues', $closed, 'text-done'],
            ['Total issues', $total, ''],
            ['Successful syncs', $succeeded, ''],
            ['Failed syncs', $failed, $failed ? 'text-danger' : ''],
        ] as [$label, $value, $color])
            <div class="flex flex-col-reverse justify-end bg-panel p-4 last:max-sm:col-span-2">
                <dt class="text-sm text-muted">{{ $label }}</dt>
                <dd class="text-3xl font-semibold tabular-nums {{ $color }}">{{ number_format($value) }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-10 flex items-baseline justify-between">
        <h2 class="text-lg font-semibold">Recent activity</h2>
        <a href="{{ route('activity.index') }}" class="focus-ring rounded text-sm text-accent hover:underline">View all</a>
    </div>

    @if ($activity->isEmpty())
        <x-empty-state title="Nothing has happened yet" class="mt-4">Syncs and webhook events will be listed here.</x-empty-state>
    @else
        <x-timeline :items="$activity" :can-retry="! $repository->is_demo" class="mt-4" />
    @endif
</x-layouts.app>
