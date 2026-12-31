@props(['status'])

@php
    $color = match ($status->value) {
        'open', 'succeeded' => 'text-good',
        'completed' => 'text-done',
        'failed' => 'text-danger',
        'queued', 'retrying' => 'text-warn',
        'running' => 'text-accent',
        default => 'text-muted',
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 whitespace-nowrap text-sm', $color]) }}>
    <span class="size-2 rounded-full bg-current" aria-hidden="true"></span>{{ $status->label() }}
</span>
