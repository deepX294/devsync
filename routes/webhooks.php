<?php

use App\Http\Controllers\GithubWebhookController;
use App\Http\Middleware\VerifyGithubSignature;
use Illuminate\Support\Facades\Route;

// Loaded without the "web" middleware: GitHub has no session or CSRF token and
// proves its identity with the signature instead.
Route::post('/webhooks/github', GithubWebhookController::class)
    ->middleware(['throttle:webhooks', VerifyGithubSignature::class])
    ->name('webhooks.github');
