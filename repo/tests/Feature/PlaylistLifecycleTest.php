<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PlaylistLifecycleTest extends TestCase
{
    public function test_playlist_publish_and_unpublish_parity(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'X', 'artist' => 'Y', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $p = $this->postJson('/api/catalog/playlists', [
            'title' => 'Mix', 'artist' => 'C', 'duration_seconds' => 1200, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ], $h)->assertStatus(201);
        $pid = $p->json('data.id');
        $this->postJson("/api/catalog/playlists/$pid/publish", [], $h)->assertOk()->assertJsonPath('data.publish_state', 'published');
        $unpub = $this->postJson("/api/catalog/playlists/$pid/unpublish", [], $h)->assertOk();
        $this->assertSame('unpublished', $unpub->json('data.publish_state'));
    }

    public function test_unauthorized_playlist_unpublish_is_denied(): void
    {
        ['token' => $adminT] = $this->makeUser();
        $h = $this->authHeaders($adminT);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'X', 'artist' => 'Y', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $pid = $this->postJson('/api/catalog/playlists', [
            'title' => 'Mix', 'artist' => 'C', 'duration_seconds' => 1200, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ], $h)->json('data.id');

        $r = Role::where('name', 'guest')->first();
        $g = User::create(['username' => 'g_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $login = $this->postJson('/api/auth/login', ['username' => $g->username, 'password' => 'Password-12345'])->json('data.access_token');
        $this->postJson("/api/catalog/playlists/$pid/unpublish", [], $this->authHeaders($login))->assertStatus(403);
    }

    public function test_playlist_unpublish_writes_audit_entry(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'X', 'artist' => 'Y', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $pid = $this->postJson('/api/catalog/playlists', [
            'title' => 'Mix', 'artist' => 'C', 'duration_seconds' => 1200, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ], $h)->json('data.id');
        $this->postJson("/api/catalog/playlists/$pid/publish", [], $h)->assertOk();
        $before = AuditEntry::where('action', 'LIKE', '%playlists/'.$pid.'/unpublish')->count();
        $this->postJson("/api/catalog/playlists/$pid/unpublish", [], $h)->assertOk();
        $after = AuditEntry::where('action', 'LIKE', '%playlists/'.$pid.'/unpublish')->count();
        $this->assertGreaterThan($before, $after);
    }
}
