<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Direct GET-by-id and listing endpoints not exercised elsewhere — closes the
 * uncovered-endpoint gaps identified by the audit.
 */
class EndpointCoverageTest extends TestCase
{
    public function test_get_album_by_id(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $a = $this->postJson('/api/catalog/albums', [
            'title' => 'Eclipse', 'artist' => 'Solar', 'duration_seconds' => 1200, 'audio_quality' => 'MP3_320',
        ], $h)->assertStatus(201)->json('data');

        $r = $this->getJson('/api/catalog/albums/'.$a['id'], $h)->assertOk();
        $this->assertSame($a['id'], $r->json('data.id'));
        $this->assertSame('Eclipse', $r->json('data.title'));
        $this->assertSame('Solar', $r->json('data.artist'));
    }

    public function test_get_album_by_id_404(): void
    {
        ['token' => $t] = $this->makeUser();
        $this->getJson('/api/catalog/albums/99999', $this->authHeaders($t))->assertStatus(404);
    }

    public function test_get_playlist_by_id(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $song = $this->postJson('/api/catalog/songs', [
            'title' => 'Track', 'artist' => 'X', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->json('data.id');
        $p = $this->postJson('/api/catalog/playlists', [
            'title' => 'Mix', 'artist' => 'Curator', 'duration_seconds' => 1500, 'audio_quality' => 'MP3_320',
            'items' => [['content_type' => 'song', 'content_id' => $song]],
        ], $h)->assertStatus(201)->json('data');

        $r = $this->getJson('/api/catalog/playlists/'.$p['id'], $h)->assertOk();
        $this->assertSame($p['id'], $r->json('data.id'));
        $this->assertSame('Mix', $r->json('data.title'));
        $this->assertCount(1, $r->json('data.items'));
    }

    public function test_get_playlist_by_id_404(): void
    {
        ['token' => $t] = $this->makeUser();
        $this->getJson('/api/catalog/playlists/99999', $this->authHeaders($t))->assertStatus(404);
    }

    public function test_get_notifications_templates_lists_templates(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $tpl = $this->postJson('/api/notifications/templates', [
            'name' => 'cov_'.uniqid(), 'body_template' => 'Hello {{name}}',
        ], $h)->assertStatus(201)->json('data');

        $r = $this->getJson('/api/notifications/templates', $h)->assertOk();
        $this->assertNotEmpty($r->json('data'));
        $names = collect($r->json('data'))->pluck('name')->all();
        $this->assertContains($tpl['name'], $names);
    }

    public function test_get_notifications_templates_requires_permission(): void
    {
        $r = Role::where('name', 'guest')->first();
        $u = User::create(['username' => 'cov_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $login = $this->postJson('/api/auth/login', ['username' => $u->username, 'password' => 'Password-12345'])->json('data.access_token');
        $this->getJson('/api/notifications/templates', $this->authHeaders($login))->assertStatus(403);
    }

    public function test_get_discipline_record_by_id(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $r = Role::where('name', 'guest')->first();
        $subject = User::create(['username' => 's_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);

        $type = $this->postJson('/api/discipline/types', ['name' => 'Cov_'.uniqid(), 'category' => 'penalty'], $h)->json('data');
        $rec = $this->postJson('/api/discipline/records', [
            'subject_user_id' => $subject->id, 'type_id' => $type['id'], 'reason' => 'test',
        ], $h)->assertStatus(201)->json('data');

        $body = $this->getJson('/api/discipline/records/'.$rec['id'], $h)->assertOk();
        $this->assertSame($rec['id'], $body->json('data.id'));
        $this->assertSame($subject->id, $body->json('data.subject_user_id'));
        // history relation is loaded
        $this->assertNotNull($body->json('data.history'));
    }

    public function test_get_discipline_record_by_id_404(): void
    {
        ['token' => $t] = $this->makeUser();
        $this->getJson('/api/discipline/records/99999', $this->authHeaders($t))->assertStatus(404);
    }
}
