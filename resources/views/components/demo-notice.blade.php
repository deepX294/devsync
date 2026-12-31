@props(['repository'])

@if ($repository?->is_demo)
    <p class="mb-6 rounded-md border border-warn/40 bg-warn/10 px-4 py-3 text-sm text-warn">
        <strong class="font-semibold">Demo data.</strong> These issues and events are made up and did not come from GitHub.
    </p>
@endif
