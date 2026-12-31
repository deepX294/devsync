@props(['items', 'canRetry' => false])

<ol {{ $attributes->class('divide-y divide-line rounded-lg border border-line bg-panel') }}>
    @foreach ($items as $item)
        @php($isSync = $item instanceof App\Models\SyncRun)
        <li class="flex flex-wrap items-start gap-x-4 gap-y-2 px-4 py-3 sm:flex-nowrap">
            <x-status-badge :status="$item->status" class="w-28 shrink-0 pt-0.5" />

            <div class="min-w-0 flex-1 basis-56">
                <p>
                    @if ($isSync)
                        {{ $item->triggered_by->label() }}
                    @elseif ($item->issue_number)
                        Issue #{{ $item->issue_number }} {{ str_replace('_', ' ', $item->action) }}
                    @else
                        GitHub event: {{ $item->event }}
                    @endif
                </p>
                <p class="text-sm text-muted">
                    @if ($item->error_message)
                        <span class="text-danger">{{ $item->error_message }}</span>
                        @if ($item->retry_at)
                            Next try <x-time :value="$item->retry_at" />.
                        @endif
                    @elseif ($isSync && $item->status === App\Enums\ProcessStatus::Succeeded)
                        {{ $item->issues_seen }} checked, {{ $item->issues_created }} new, {{ $item->issues_updated }} updated, {{ $item->issues_removed }} removed
                    @elseif (! $isSync)
                        Webhook{{ match ($item->outcome) {
                            null => '',
                            App\Enums\IssueChange::Outdated => ', skipped because newer data was already saved',
                            App\Enums\IssueChange::Unchanged => ', already up to date',
                            default => ', '.$item->outcome->value.' locally',
                        } }}
                    @endif
                    @if ($item->attempts > 1)
                        ({{ $item->attempts }} attempts)
                    @endif
                </p>
            </div>

            @if ($canRetry && $item->status === App\Enums\ProcessStatus::Failed)
                <form method="POST" action="{{ $isSync ? route('sync.retry', $item) : route('webhooks.retry', $item) }}">
                    @csrf
                    <button class="button-quiet">Retry</button>
                </form>
            @endif

            <x-time :value="$item->created_at" class="shrink-0 pt-0.5 text-sm text-muted" />
        </li>
    @endforeach
</ol>
