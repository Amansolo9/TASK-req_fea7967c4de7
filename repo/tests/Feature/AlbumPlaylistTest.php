<?php

namespace Tests\Feature;

use Tests\TestCase;

class AlbumPlaylistTest extends TestCase
{
    private function strictAlbum(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Nebula',
            'artist' => 'A1',
            'duration_seconds' => 1800,
            'audio_quality' => 'MP3_320',
        ], $overrides);
    }

    private function strictPlaylist(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Mix',
            'artist' => 'Curator',
            'duration_seconds' => 2400,
            'audio_quality' => 'MP3_320',
        ], $overrides);
    }

    public function test_album_create_and_lifecycle(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $a = $this->postJson('/api/catalog/albums', $this->strictAlbum(['tags' => ['indie']]), $h)->assertStatus(201);
        $id = $a->json('data.id');
        $this->getJson('/api/catalog/albums', $h)->assertOk();
        $this->postJson("/api/catalog/albums/$id/publish", [], $h)->assertOk()->assertJsonPath('data.publish_state', 'published');
        $this->postJson("/api/catalog/albums/$id/unpublish", [], $h)->assertOk()->assertJsonPath('data.publish_state', 'unpublished');
    }

    public function test_playlist_create_with_items_and_publish(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'Item Song', 'artist' => 'X', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $p = $this->postJson('/api/catalog/playlists', $this->strictPlaylist([
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ]), $h)->assertStatus(201);
        $pid = $p->json('data.id');
        $this->postJson("/api/catalog/playlists/$pid/publish", [], $h)->assertOk()->assertJsonPath('data.publish_state', 'published');
        $this->getJson('/api/catalog/playlists', $h)->assertOk();
    }

    // --- Strict catalog metadata contract (Option A): songs / albums / playlists ---

    public function test_album_rejects_missing_required_fields(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        // Title-only — missing artist, duration_seconds, audio_quality.
        $this->postJson('/api/catalog/albums', ['title' => 'T'], $h)->assertStatus(422);
        // Missing audio_quality.
        $this->postJson('/api/catalog/albums', [
            'title' => 'T', 'artist' => 'A', 'duration_seconds' => 1800,
        ], $h)->assertStatus(422);
        // Missing duration_seconds.
        $this->postJson('/api/catalog/albums', [
            'title' => 'T', 'artist' => 'A', 'audio_quality' => 'MP3_320',
        ], $h)->assertStatus(422);
    }

    public function test_album_rejects_invalid_strict_fields(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        // duration_seconds out of bounds.
        $this->postJson('/api/catalog/albums', $this->strictAlbum(['duration_seconds' => 0]), $h)->assertStatus(422);
        $this->postJson('/api/catalog/albums', $this->strictAlbum(['duration_seconds' => 7201]), $h)->assertStatus(422);
        // audio_quality not in enum.
        $this->postJson('/api/catalog/albums', $this->strictAlbum(['audio_quality' => 'OGG_VORBIS']), $h)->assertStatus(422);
    }

    public function test_playlist_rejects_missing_required_fields(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $this->postJson('/api/catalog/playlists', [], $h)->assertStatus(422);
        $this->postJson('/api/catalog/playlists', ['title' => 'P'], $h)->assertStatus(422);
        $this->postJson('/api/catalog/playlists', [
            'title' => 'P', 'artist' => 'C', 'duration_seconds' => 600,
        ], $h)->assertStatus(422);
    }

    public function test_playlist_rejects_invalid_strict_fields(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $this->postJson('/api/catalog/playlists', $this->strictPlaylist(['duration_seconds' => 0]), $h)->assertStatus(422);
        $this->postJson('/api/catalog/playlists', $this->strictPlaylist(['audio_quality' => 'WAV']), $h)->assertStatus(422);
    }

    public function test_album_persists_strict_metadata(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $resp = $this->postJson('/api/catalog/albums', $this->strictAlbum([
            'duration_seconds' => 3600,
            'audio_quality' => 'FLAC_24_96',
        ]), $h)->assertStatus(201);
        $this->assertSame(3600, $resp->json('data.duration_seconds'));
        $this->assertSame('FLAC_24_96', $resp->json('data.audio_quality'));
    }

    public function test_playlist_persists_strict_metadata(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $resp = $this->postJson('/api/catalog/playlists', $this->strictPlaylist([
            'duration_seconds' => 1500,
            'audio_quality' => 'FLAC_16_44',
        ]), $h)->assertStatus(201);
        $this->assertSame(1500, $resp->json('data.duration_seconds'));
        $this->assertSame('FLAC_16_44', $resp->json('data.audio_quality'));
    }

    public function test_album_normalizes_tags_like_songs(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $resp = $this->postJson('/api/catalog/albums', $this->strictAlbum([
            'title' => 'TagAlbum',
            'tags' => ['Indie', 'INDIE', 'rock-n-roll', 'Indie'],
        ]), $h)->assertStatus(201);
        $tokens = collect($resp->json('data.tags'))->pluck('token')->all();
        sort($tokens);
        $this->assertSame(['indie', 'rock-n-roll'], $tokens);
    }

    public function test_playlist_normalizes_tags_like_songs(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $resp = $this->postJson('/api/catalog/playlists', $this->strictPlaylist([
            'tags' => ['Chill', 'CHILL', 'lo-fi'],
        ]), $h)->assertStatus(201);
        $tokens = collect($resp->json('data.tags'))->pluck('token')->all();
        sort($tokens);
        $this->assertSame(['chill', 'lo-fi'], $tokens);
    }

    public function test_album_versioning_after_publish_unpublish(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $a = $this->postJson('/api/catalog/albums', $this->strictAlbum(['title' => 'V']), $h)->json('data');
        $this->assertSame('0.1.0', $a['semantic_version']);
        $this->assertSame('draft', $a['publish_state']);
        $pub = $this->postJson("/api/catalog/albums/{$a['id']}/publish", [], $h)->json('data');
        $this->assertSame('published', $pub['publish_state']);
        $this->assertSame('0.2.0', $pub['semantic_version']);
        $unp = $this->postJson("/api/catalog/albums/{$a['id']}/unpublish", [], $h)->json('data');
        $this->assertSame('unpublished', $unp['publish_state']);
        $this->assertSame('0.2.1', $unp['semantic_version']);
    }

    public function test_playlist_versioning_after_publish_unpublish(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'S', 'artist' => 'A', 'duration_seconds' => 60, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $p = $this->postJson('/api/catalog/playlists', $this->strictPlaylist([
            'title' => 'P',
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ]), $h)->json('data');
        $this->assertSame('0.1.0', $p['semantic_version']);
        $pub = $this->postJson("/api/catalog/playlists/{$p['id']}/publish", [], $h)->json('data');
        $this->assertSame('0.2.0', $pub['semantic_version']);
        $unp = $this->postJson("/api/catalog/playlists/{$p['id']}/unpublish", [], $h)->json('data');
        $this->assertSame('0.2.1', $unp['semantic_version']);
    }

    public function test_playlist_member_song_carries_full_strict_metadata(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        // Songs already enforce the strict contract — invalid duration is 422.
        $this->postJson('/api/catalog/songs', [
            'title' => 'Bad', 'artist' => 'A', 'duration_seconds' => 0, 'audio_quality' => 'MP3_320',
        ], $h)->assertStatus(422);

        $songId = $this->postJson('/api/catalog/songs', [
            'title' => 'Good', 'artist' => 'A', 'duration_seconds' => 120, 'audio_quality' => 'FLAC_16_44',
        ], $h)->assertStatus(201)->json('data.id');

        $p = $this->postJson('/api/catalog/playlists', $this->strictPlaylist([
            'title' => 'P',
            'items' => [['content_type' => 'song', 'content_id' => $songId]],
        ]), $h)->assertStatus(201);
        $this->assertSame('song', $p->json('data.items.0.content_type'));
        $this->assertSame($songId, $p->json('data.items.0.content_id'));
    }
}
