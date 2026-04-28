<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('songs', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->string('artist', 200);
            $t->unsignedInteger('duration_seconds');
            $t->string('audio_quality', 16);   // MP3_320, FLAC_16_44, FLAC_24_96
            $t->string('publish_state', 16)->default('draft');
            $t->string('semantic_version', 16)->default('0.1.0');
            $t->string('cover_art_file_ref', 255)->nullable();
            $t->char('cover_art_sha256', 64)->nullable();
            $t->timestamps();
            $t->index(['publish_state', 'updated_at']);
            $t->index(['artist', 'title']);
        });

        Schema::create('albums', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->string('artist', 200);
            $t->unsignedInteger('duration_seconds');
            $t->string('audio_quality', 16);   // MP3_320, FLAC_16_44, FLAC_24_96
            $t->string('publish_state', 16)->default('draft');
            $t->string('semantic_version', 16)->default('0.1.0');
            $t->string('cover_art_file_ref', 255)->nullable();
            $t->char('cover_art_sha256', 64)->nullable();
            $t->timestamps();
            $t->index(['publish_state', 'updated_at']);
            $t->index(['artist', 'title']);
        });

        Schema::create('playlists', function (Blueprint $t) {
            $t->id();
            $t->string('title', 200);
            $t->string('artist', 200);
            $t->unsignedInteger('duration_seconds');
            $t->string('audio_quality', 16);   // MP3_320, FLAC_16_44, FLAC_24_96
            $t->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('publish_state', 16)->default('draft');
            $t->string('semantic_version', 16)->default('0.1.0');
            $t->string('cover_art_file_ref', 255)->nullable();
            $t->char('cover_art_sha256', 64)->nullable();
            $t->timestamps();
            $t->index(['publish_state', 'updated_at']);
            $t->index(['artist', 'title']);
        });

        Schema::create('catalog_tags', function (Blueprint $t) {
            $t->id();
            $t->string('token', 24)->unique();
        });

        Schema::create('song_tags', function (Blueprint $t) {
            $t->foreignId('song_id')->constrained('songs')->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained('catalog_tags')->cascadeOnDelete();
            $t->primary(['song_id', 'tag_id']);
            $t->index('tag_id');
        });

        Schema::create('album_tags', function (Blueprint $t) {
            $t->foreignId('album_id')->constrained('albums')->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained('catalog_tags')->cascadeOnDelete();
            $t->primary(['album_id', 'tag_id']);
            $t->index('tag_id');
        });

        Schema::create('playlist_tags', function (Blueprint $t) {
            $t->foreignId('playlist_id')->constrained('playlists')->cascadeOnDelete();
            $t->foreignId('tag_id')->constrained('catalog_tags')->cascadeOnDelete();
            $t->primary(['playlist_id', 'tag_id']);
            $t->index('tag_id');
        });

        Schema::create('playlist_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('playlist_id')->constrained('playlists')->cascadeOnDelete();
            $t->string('content_type', 16); // song, album
            $t->unsignedBigInteger('content_id');
            $t->unsignedInteger('order_index')->default(0);
            $t->index(['playlist_id', 'order_index']);
        });

        Schema::create('catalog_lifecycle_history', function (Blueprint $t) {
            $t->id();
            $t->string('resource_type', 16);
            $t->unsignedBigInteger('resource_id');
            $t->string('old_publish_state', 16)->nullable();
            $t->string('new_publish_state', 16);
            $t->string('old_version', 16)->nullable();
            $t->string('new_version', 16);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['resource_type', 'resource_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_lifecycle_history');
        Schema::dropIfExists('playlist_items');
        Schema::dropIfExists('playlist_tags');
        Schema::dropIfExists('album_tags');
        Schema::dropIfExists('song_tags');
        Schema::dropIfExists('catalog_tags');
        Schema::dropIfExists('playlists');
        Schema::dropIfExists('albums');
        Schema::dropIfExists('songs');
    }
};
