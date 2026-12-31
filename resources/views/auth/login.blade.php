<x-layouts.base title="Log in">
    <main class="mx-auto flex min-h-dvh w-full max-w-sm flex-col justify-center px-6 py-12">
        <h1 class="text-2xl font-semibold">Log in to {{ config('app.name') }}</h1>
        <p class="mt-1 text-muted">Monitor your GitHub issue syncs.</p>

        <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
            @csrf

            <div>
                <label for="email" class="text-sm font-medium">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    autocomplete="username"
                    required
                    autofocus
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                    class="field"
                >
                @error('email')
                    <p id="email-error" role="alert" class="mt-2 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="text-sm font-medium">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                    class="field"
                >
                @error('password')
                    <p id="password-error" role="alert" class="mt-2 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit" class="focus-ring w-full rounded-md bg-ink px-4 py-2.5 font-medium text-canvas hover:bg-white">Log in</button>
        </form>
    </main>
</x-layouts.base>
