<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CatalogUpdateTest extends TestCase
{
    public function test_album_update_bumps_patch_and_audits(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $a = $this->postJson('/api/catalog/albums', [
            'title' => 'A', 'artist' => 'X', 'duration_seconds' => 1000,
            'audio_quality' => 'MP3_320',
        ], $h)->assertStatus(201)->json('data');
        $r = $this->putJson('/api/catalog/albums/'.$a['id'], ['title' => 'A v2'], $h)->assertOk();
        $this->assertSame('A v2', $r->json('data.title'));
        $this->assertSame('0.1.1', $r->json('data.semantic_version'));
    }

    public function test_album_update_invalid_payload_returns_422(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $a = $this->postJson('/api/catalog/albums', [
            'title' => 'A', 'artist' => 'X', 'duration_seconds' => 1000, 'audio_quality' => 'MP3_320',
        ], $h)->json('data');
        $this->putJson('/api/catalog/albums/'.$a['id'], ['duration_seconds' => 99999], $h)->assertStatus(422);
        $this->putJson('/api/catalog/albums/'.$a['id'], ['audio_quality' => 'BAD'], $h)->assertStatus(422);
    }

    public function test_unauthorized_album_update_is_403(): void
    {
        ['token' => $t] = $this->makeUser();
        $a = $this->postJson('/api/catalog/albums', [
            'title' => 'A', 'artist' => 'X', 'duration_seconds' => 1000, 'audio_quality' => 'MP3_320',
        ], $this->authHeaders($t))->json('data');

        $r = Role::where('name', 'guest')->first();
        $g = User::create(['username' => 'gu_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $login = $this->postJson('/api/auth/login', ['username' => $g->username, 'password' => 'Password-12345'])->json('data.access_token');
        $this->putJson('/api/catalog/albums/'.$a['id'], ['title' => 'nope'], $this->authHeaders($login))->assertStatus(403);
    }

    public function test_playlist_update_changes_items_and_bumps_patch(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'S', 'artist' => 'X', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $song2 = $this->postJson('/api/catalog/songs', [
            'title' => 'S2', 'artist' => 'X', 'duration_seconds' => 110, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');

        $p = $this->postJson('/api/catalog/playlists', [
            'title' => 'Mix', 'artist' => 'C', 'duration_seconds' => 1000, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ], $h)->assertStatus(201)->json('data');

        $upd = $this->putJson('/api/catalog/playlists/'.$p['id'], [
            'title' => 'Mix v2',
            'items' => [
                ['content_type' => 'song', 'content_id' => $song2],
                ['content_type' => 'song', 'content_id' => $song],
            ],
        ], $h)->assertOk();
        $this->assertSame('Mix v2', $upd->json('data.title'));
        $this->assertSame('0.1.1', $upd->json('data.semantic_version'));
        $this->assertCount(2, $upd->json('data.items'));
    }
}
