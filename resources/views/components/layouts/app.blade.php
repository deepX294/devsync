@props(['title'])

<x-layouts.base :title="$title">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-10 focus:rounded-md focus:bg-ink focus:px-3 focus:py-2 focus:text-canvas">
        Skip to content
    </a>

    <div class="min-h-dvh md:grid md:grid-cols-[15rem_1fr]">
        <aside class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line bg-panel px-4 py-3 md:sticky md:top-0 md:h-dvh md:flex-col md:items-stretch md:border-b-0 md:border-r md:p-4">
            <a href="{{ route('dashboard') }}" class="focus-ring rounded-md px-2 py-1 font-semibold">{{ config('app.name') }}</a>

            <nav aria-label="Main" class="order-last flex w-full gap-1 md:order-none md:mt-2 md:flex-col">
                @foreach (['dashboard' => 'Dashboard', 'issues.index' => 'Issues', 'activity.index' => 'Activity'] as $name => $label)
                    <a
                        href="{{ route($name) }}"
                        @if (request()->routeIs($name)) aria-current="page" @endif
                        class="focus-ring block rounded-md px-3 py-2 text-sm text-muted hover:text-ink aria-[current=page]:bg-raised aria-[current=page]:text-ink"
                    >{{ $label }}</a>
                @endforeach
            </nav>

            <div class="ml-auto flex min-w-0 items-center gap-3 md:ml-0 md:mt-auto md:border-t md:border-line md:pt-4">
                <div class="hidden min-w-0 flex-1 px-2 md:block">
                    <p class="truncate text-sm font-medium">{{ auth()->user()->name }}</p>
                    <p class="truncate text-xs text-muted">{{ auth()->user()->email }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="focus-ring rounded-md px-3 py-2 text-sm text-muted hover:bg-raised hover:text-ink">Log out</button>
                </form>
            </div>
        </aside>

        <main id="main" class="px-4 py-8 md:px-10 md:py-10">
            <div class="mx-auto max-w-5xl">
                @if (session('status'))
                    <p role="status" class="mb-6 rounded-md border border-line bg-raised px-4 py-3 text-sm">{{ session('status') }}</p>
                @endif
                @if (session('error'))
                    <p role="alert" class="mb-6 rounded-md border border-danger/40 bg-danger/10 px-4 py-3 text-sm text-danger">{{ session('error') }}</p>
                @endif

                {{ $slot }}
            </div>
        </main>
    </div>
</x-layouts.base>
