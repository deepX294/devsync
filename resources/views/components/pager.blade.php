@props(['paginator'])

@if ($paginator->hasPages())
    <nav aria-label="Pages" class="mt-4 flex items-center justify-between gap-4 text-sm text-muted">
        <span>Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
        <span class="flex gap-2">
            @if ($paginator->previousPageUrl())
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="button-quiet text-ink">Previous</a>
            @endif
            @if ($paginator->nextPageUrl())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="button-quiet text-ink">Next</a>
            @endif
        </span>
    </nav>
@endif
