@props(['configured'])

@if ($configured)
    <form method="POST" action="{{ route('repository.store') }}" x-data="{ busy: false }" @submit="busy = true" class="mt-4">
        @csrf
        <button class="button" :disabled="busy">
            <span x-show="!busy">Connect {{ $configured }}</span>
            <span x-show="busy" x-cloak>Connecting…</span>
        </button>
    </form>
@else
    <p class="mt-3">Set <code class="text-ink">DEVSYNC_GITHUB_REPOSITORY</code> in your <code class="text-ink">.env</code> file, then reload this page.</p>
@endif
