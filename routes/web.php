<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\WebhookRetryController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/issues', IssueController::class)->name('issues.index');
    Route::get('/activity', ActivityController::class)->name('activity.index');
    Route::get('/sync', [SyncController::class, 'show'])->name('sync.show');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::middleware('throttle:sync')->group(function () {
        Route::post('/repository', [RepositoryController::class, 'store'])->name('repository.store');
        Route::post('/sync', [SyncController::class, 'store'])->name('sync.store');
        Route::post('/sync-runs/{syncRun}/retry', [SyncController::class, 'retry'])->name('sync.retry');
        Route::post('/webhook-deliveries/{delivery}/retry', WebhookRetryController::class)->name('webhooks.retry');
    });
});
