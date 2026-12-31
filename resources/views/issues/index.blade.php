<x-layouts.app title="Issues">
    <x-demo-notice :repository="$repository" />

    <h1 class="text-2xl font-semibold">Issues</h1>

    @if ($repository === null)
        <x-empty-state title="No repository connected" class="mt-8 max-w-2xl">
            <a href="{{ route('dashboard') }}" class="text-accent hover:underline">Connect one on the dashboard</a> to see its issues.
        </x-empty-state>
    @else
        <form method="GET" action="{{ route('issues.index') }}" role="search" class="mt-6 flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1 basis-60">
                <label for="search" class="text-sm font-medium">Title or number</label>
                <input id="search" name="search" type="search" value="{{ $search }}" maxlength="100" class="field">
            </div>
            <div>
                <label for="status" class="text-sm font-medium">Status</label>
                <select id="status" name="status" class="field">
                    <option value="">All</option>
                    @foreach (App\Enums\IssueStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected($status === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button h-11">Search</button>
        </form>

        @if ($issues->isEmpty())
            @if ($search !== '' || $status)
                <x-empty-state title="No matching issues" class="mt-6">
                    <a href="{{ route('issues.index') }}" class="text-accent hover:underline">Clear the search</a> to see all issues.
                </x-empty-state>
            @else
                <x-empty-state title="No issues yet" class="mt-6">Issues appear here after the first successful sync.</x-empty-state>
            @endif
        @else
            <p class="mt-6 text-sm text-muted">{{ $issues->total() }} {{ Str::plural('issue', $issues->total()) }}</p>
            <div class="mt-2 overflow-x-auto rounded-lg border border-line bg-panel">
                <table class="w-full text-left">
                    <thead class="border-b border-line text-sm text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Issue</th>
                            <th scope="col" class="px-4 py-3 font-medium">Status</th>
                            <th scope="col" class="hidden px-4 py-3 font-medium sm:table-cell">Author</th>
                            <th scope="col" class="hidden px-4 py-3 font-medium sm:table-cell">Updated</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($issues as $issue)
                            <tr>
                                <td class="px-4 py-3">
                                    <span class="mr-1 text-muted tabular-nums">#{{ $issue->number }}</span>
                                    {{-- The link is built here. URLs from GitHub payloads are never stored. --}}
                                    @if ($repository->is_demo)
                                        <span class="wrap-anywhere">{{ $issue->title }}</span>
                                    @else
                                        <a href="https://github.com/{{ $repository->full_name }}/issues/{{ $issue->number }}" target="_blank" rel="noopener noreferrer" class="focus-ring rounded wrap-anywhere hover:underline">{{ $issue->title }}</a>
                                    @endif
                                </td>
                                <td class="px-4 py-3"><x-status-badge :status="$issue->status" /></td>
                                <td class="hidden px-4 py-3 text-sm text-muted sm:table-cell">{{ $issue->author ?? 'Deleted user' }}</td>
                                <td class="hidden px-4 py-3 text-sm whitespace-nowrap text-muted sm:table-cell"><x-time :value="$issue->github_updated_at" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-pager :paginator="$issues" />
        @endif
    @endif
</x-layouts.app>
