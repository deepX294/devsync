<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repositories', function (Blueprint $table) {
            $table->id();
            // Null only for demo data. MySQL allows many nulls in a unique index.
            $table->unsignedBigInteger('github_id')->nullable()->unique();
            $table->string('full_name')->index();
            $table->boolean('is_demo')->default(false);
            $table->dateTime('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('github_id');
            $table->unsignedInteger('number');
            $table->string('title', 512);
            $table->string('status', 20);
            $table->string('author')->nullable();
            $table->dateTime('github_created_at');
            $table->dateTime('github_updated_at');
            $table->dateTime('closed_at')->nullable();
            // Set when the issue was deleted or transferred on GitHub.
            $table->dateTime('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['repository_id', 'github_id']);
            $table->unique(['repository_id', 'number']);
            $table->index(['repository_id', 'removed_at', 'status']);
        });

        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            // Holds repository_id while the run is active and null afterwards, so
            // the unique index allows one active run per repository.
            $table->unsignedBigInteger('active_repository_id')->nullable()->unique();
            $table->string('triggered_by', 20);
            $table->string('status', 20);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('issues_seen')->default(0);
            $table->unsignedInteger('issues_created')->default(0);
            $table->unsignedInteger('issues_updated')->default(0);
            $table->unsignedInteger('issues_removed')->default(0);
            $table->string('error_message')->nullable();
            $table->dateTime('retry_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['repository_id', 'created_at']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repository_id')->constrained()->cascadeOnDelete();
            // GitHub's X-GitHub-Delivery header. The unique index is what makes
            // processing idempotent, even for two simultaneous requests.
            $table->uuid('delivery_id')->unique();
            $table->string('event', 50);
            $table->string('action', 50)->nullable();
            $table->unsignedInteger('issue_number')->nullable();
            // Only the validated fields the job needs, cleared after success.
            $table->json('issue_data')->nullable();
            $table->string('status', 20);
            $table->string('outcome', 20)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error_message')->nullable();
            $table->dateTime('retry_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['repository_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('sync_runs');
        Schema::dropIfExists('issues');
        Schema::dropIfExists('repositories');
    }
};
