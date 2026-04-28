<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Immutable: no updated_at, no UPDATE allowed at app layer.
        Schema::create('behavior_events', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('event_type', 16);  // browse, search, click, favorite, rate, comment
            $t->string('target_type', 16); // song, album, playlist, query
            $t->unsignedBigInteger('target_id')->nullable();
            $t->json('payload_blob')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'created_at']);
            $t->index(['event_type', 'created_at']);
            $t->index(['target_type', 'target_id']);
        });

        Schema::create('behavior_event_dedupe_keys', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('event_type', 16);
            $t->string('target_type', 16)->default('unknown');   // disambiguates same-id across types
            $t->unsignedBigInteger('target_id')->default(0);     // PK column must be NOT NULL
            $t->unsignedBigInteger('window_bucket');             // floor(unix_ts / window_seconds)
            $t->timestamp('created_at')->useCurrent();
            $t->primary(['user_id', 'event_type', 'target_type', 'target_id', 'window_bucket']);
        });

        Schema::create('interest_tags', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('tag', 24);
            $t->double('score')->default(0);
            $t->timestamp('updated_at')->useCurrent();
            $t->primary(['user_id', 'tag']);
            $t->index('tag');
        });

        Schema::create('preference_vectors', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->json('vector_blob');
            $t->timestamp('updated_at')->useCurrent();
        });

        Schema::create('popularity_aggregates', function (Blueprint $t) {
            $t->string('target_type', 16);
            $t->unsignedBigInteger('target_id');
            $t->unsignedSmallInteger('window_days');
            $t->double('score')->default(0);
            $t->timestamp('computed_at')->useCurrent();
            $t->primary(['target_type', 'target_id', 'window_days']);
            $t->index(['window_days', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('popularity_aggregates');
        Schema::dropIfExists('preference_vectors');
        Schema::dropIfExists('interest_tags');
        Schema::dropIfExists('behavior_event_dedupe_keys');
        Schema::dropIfExists('behavior_events');
    }
};
