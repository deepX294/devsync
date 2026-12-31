<x-layouts.app title="Activity">
    <x-demo-notice :repository="$repository" />

    <h1 class="text-2xl font-semibold">Activity</h1>
    <p class="mt-1 text-muted">Every sync and webhook event, newest first.</p>

    <nav aria-label="Filter by status" class="mt-6 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('activity.index') }}" @if (! $status) aria-current="true" @endif class="button-quiet aria-[current=true]:border-accent">All</a>
        @foreach (App\Enums\ProcessStatus::cases() as $case)
            <a href="{{ route('activity.index', ['status' => $case->value]) }}" @if ($status === $case->value) aria-current="true" @endif class="button-quiet aria-[current=true]:border-accent">{{ $case->label() }}</a>
        @endforeach
    </nav>

    @if ($activity === null || $activity->isEmpty())
        <x-empty-state :title="$status ? 'No activity with this status' : 'Nothing has happened yet'" class="mt-6">Syncs and webhook events are listed here.</x-empty-state>
    @else
        <x-timeline :items="$activity" :can-retry="! $repository->is_demo" class="mt-6" />
        <x-pager :paginator="$activity" />
    @endif
</x-layouts.app>
