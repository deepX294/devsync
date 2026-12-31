<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower($email) : '';

            $tooMany = fn () => redirect()->route('login')->withErrors([
                'email' => 'Too many login attempts. Please wait a minute and try again.',
            ]);

            return [
                // Slows down guessing one account's password.
                Limit::perMinute(5)->by('email:'.$email.'|'.$request->ip())->response($tooMany),
                // Slows down trying many accounts from one address.
                Limit::perMinute(20)->by('ip:'.$request->ip())->response($tooMany),
            ];
        });

        // Buttons that cause GitHub API requests or queue jobs.
        RateLimiter::for('sync', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(300)->by($request->ip()));
    }
}
