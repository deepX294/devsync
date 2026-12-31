@props(['title'])

<div {{ $attributes->class('rounded-lg border border-line bg-panel p-6') }}>
    <h2 class="font-medium">{{ $title }}</h2>
    <div class="mt-1 text-muted">{{ $slot }}</div>
</div>
