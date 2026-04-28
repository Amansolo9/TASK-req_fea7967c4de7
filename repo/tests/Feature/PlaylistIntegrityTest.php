<?php

namespace Tests\Feature;

use Tests\TestCase;

class PlaylistIntegrityTest extends TestCase
{
    public function test_invalid_content_id_is_rejected(): void
    {
        ['token' => $t] = $this->makeUser();
        $r = $this->postJson('/api/catalog/playlists', [
            'title' => 'X', 'artist' => 'C', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'song', 'content_id' => 999999]],
        ], $this->authHeaders($t));
        $r->assertStatus(422);
    }

    public function test_invalid_content_type_is_rejected(): void
    {
        ['token' => $t] = $this->makeUser();
        $r = $this->postJson('/api/catalog/playlists', [
            'title' => 'X', 'artist' => 'C', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'video', 'content_id' => 1]],
        ], $this->authHeaders($t));
        $r->assertStatus(422);
    }

    public function test_update_cannot_introduce_dangling_reference(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'S', 'artist' => 'X', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $p = $this->postJson('/api/catalog/playlists', [
            'title' => 'M', 'artist' => 'C', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ], $h)->assertStatus(201)->json('data');
        $this->putJson('/api/catalog/playlists/'.$p['id'], [
            'items' => [['content_type' => 'song', 'content_id' => 999999]],
        ], $h)->assertStatus(422);
    }
}
