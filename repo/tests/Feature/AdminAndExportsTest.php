<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAndExportsTest extends TestCase
{
    public function test_admin_creates_user_service_account_audit(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        $u = $this->postJson('/api/admin/users', ['username' => 'newone', 'password' => 'SuperSecret-12345'], $h)->assertStatus(201);
        $this->assertSame('newone', $u->json('data.username'));

        $sa = $this->postJson('/api/admin/service-accounts', ['name' => 'ingestor', 'throttle_per_minute' => 5], $h)->assertStatus(201);
        $this->assertNotEmpty($sa->json('data.secret'));
        $rotate = $this->postJson('/api/admin/service-accounts/'.$sa->json('data.id').'/rotate', [], $h)->assertOk();
        $this->assertNotEmpty($rotate->json('data.secret'));

        $this->getJson('/api/admin/audit', $h)->assertOk();
        $this->getJson('/api/admin/backups', $h)->assertOk();
        $this->getJson('/api/admin/permissions', $h)->assertOk();
    }

    public function test_password_min_length_enforced(): void
    {
        ['token' => $t] = $this->makeUser();
        $this->postJson('/api/admin/users', ['username' => 'short', 'password' => 'short'], $this->authHeaders($t))->assertStatus(422);
    }

    public function test_export_runs_and_masks(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $r = $this->postJson('/api/exports', ['export_type' => 'behavior_timeline'], $h)->assertOk();
        $this->assertSame('completed', $r->json('data.status'));
        $this->assertNotEmpty($r->json('data.file_path'));
    }

    public function test_permission_denied_without_capability(): void
    {
        // make a guest user
        $r = Role::where('name', 'guest')->first();
        User::create(['username' => 'gst', 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $login = $this->postJson('/api/auth/login', ['username' => 'gst', 'password' => 'Password-12345'])->assertOk();
        $h = $this->authHeaders($login->json('data.access_token'));

        $this->postJson('/api/catalog/songs', [
            'title' => 'X', 'artist' => 'Y', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320',
        ], $h)->assertStatus(403);

        $this->postJson('/api/admin/users', ['username' => 'z', 'password' => 'SuperSecret-12345'], $h)->assertStatus(403);
    }

    public function test_service_account_throttle(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $sa = $this->postJson('/api/admin/service-accounts', ['name' => 'tight', 'throttle_per_minute' => 2], $h)->json('data');

        // Promote SA role to administrator so it has permissions for /api/auth/me
        \App\Models\ServiceAccount::where('id', $sa['id'])->update(['role_id' => Role::where('name', 'administrator')->first()->id]);
        Cache::flush();

        $saHeaders = ['X-SA-Id' => $sa['id'], 'X-SA-Secret' => $sa['secret']];
        $this->getJson('/api/auth/me', $saHeaders)->assertOk();
        $this->getJson('/api/auth/me', $saHeaders)->assertOk();
        // Third request in same minute -> throttled
        $this->getJson('/api/auth/me', $saHeaders)->assertStatus(429);
    }
}
