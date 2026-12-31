<x-layouts.app title="Dashboard">
    <h1 class="text-2xl font-semibold">Dashboard</h1>

    <x-empty-state title="No repository connected" class="mt-8 max-w-2xl">
        <p>Issue counts and sync history will appear here once a GitHub repository is connected.</p>
        <x-connect-form :configured="$configured" />
    </x-empty-state>
</x-layouts.app>
