<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('actor_type', 16)->default('user'); // user, service_account, system
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action', 96);
            $t->string('resource_type', 64);
            $t->string('resource_id', 64)->nullable();
            $t->string('request_id', 64)->nullable();
            $t->char('before_hash', 64)->nullable();
            $t->char('after_hash', 64)->nullable();
            $t->json('before_redacted')->nullable();
            $t->json('after_redacted')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('request_id');
            $t->index(['resource_type', 'resource_id']);
            $t->index(['actor_id', 'created_at']);
        });

        Schema::create('export_runs', function (Blueprint $t) {
            $t->id();
            $t->string('export_type', 32);
            $t->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('request_id', 64)->nullable();
            $t->string('file_path', 255)->nullable();
            $t->string('status', 16)->default('queued'); // queued, running, completed, failed
            $t->json('parameters')->nullable();
            $t->timestamps();
        });

        Schema::create('backup_runs', function (Blueprint $t) {
            $t->id();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->string('status', 16)->default('running'); // running, completed, failed
            $t->string('target_path', 255)->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
        });

        Schema::create('structured_logs_index', function (Blueprint $t) {
            $t->id();
            $t->string('request_id', 64)->index();
            $t->string('level', 16);
            $t->string('event_type', 64);
            $t->timestamp('created_at')->useCurrent();
            $t->index(['event_type', 'created_at']);
        });

        // Laravel queue tables
        Schema::create('jobs', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('queue')->index();
            $t->longText('payload');
            $t->unsignedTinyInteger('attempts');
            $t->unsignedInteger('reserved_at')->nullable();
            $t->unsignedInteger('available_at');
            $t->unsignedInteger('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->unique();
            $t->text('connection');
            $t->text('queue');
            $t->longText('payload');
            $t->longText('exception');
            $t->timestamp('failed_at')->useCurrent();
        });

        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->integer('expiration');
        });
        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->integer('expiration');
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('structured_logs_index');
        Schema::dropIfExists('backup_runs');
        Schema::dropIfExists('export_runs');
        Schema::dropIfExists('audit_log');
    }
};
