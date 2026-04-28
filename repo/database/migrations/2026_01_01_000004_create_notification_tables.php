<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name', 96)->unique();
            $t->text('body_template');
            $t->json('variable_schema')->nullable(); // {"username":"string", ...}
            $t->boolean('active_flag')->default(true);
            $t->timestamps();
        });

        Schema::create('notification_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('template_id')->constrained('notification_templates')->cascadeOnDelete();
            $t->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('recipient_count');
            $t->string('status', 16)->default('queued'); // queued, processing, completed, failed
            $t->timestamps();
        });

        // Immutable: notifications are append-only events.
        Schema::create('notifications', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->foreignId('run_id')->nullable()->constrained('notification_runs')->nullOnDelete();
            $t->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('notification_templates')->nullOnDelete();
            $t->text('rendered_body');
            $t->string('delivery_state', 16)->default('queued'); // queued, delivered, failed, retried, abandoned, canceled
            $t->timestamp('created_at')->useCurrent();
            $t->index(['recipient_user_id', 'created_at']);
            $t->index(['delivery_state']);
        });

        Schema::create('notification_receipts', function (Blueprint $t) {
            $t->foreignId('notification_id')->constrained('notifications')->cascadeOnDelete();
            $t->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->primary(['notification_id', 'recipient_user_id']);
        });

        Schema::create('notification_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('template_id')->constrained('notification_templates')->cascadeOnDelete();
            $t->boolean('enabled')->default(true);
            $t->json('preferences')->nullable();   // optional scope/topic filters
            $t->timestamps();
            $t->unique(['user_id', 'template_id']);
        });

        Schema::create('notification_frequency_counters', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('template_id')->constrained('notification_templates')->cascadeOnDelete();
            $t->string('hour_bucket', 13); // YYYYMMDDHH
            $t->unsignedSmallInteger('send_count')->default(0);
            $t->primary(['user_id', 'template_id', 'hour_bucket']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_subscriptions');
        Schema::dropIfExists('notification_frequency_counters');
        Schema::dropIfExists('notification_receipts');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_runs');
        Schema::dropIfExists('notification_templates');
    }
};
