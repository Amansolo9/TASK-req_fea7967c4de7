<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_login_success_and_me_and_logout(): void
    {
        $r = Role::where('name', 'administrator')->first();
        User::create(['username' => 'alice', 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);

        $login = $this->postJson('/api/auth/login', ['username' => 'alice', 'password' => 'Password-12345']);
        $login->assertOk()->assertJsonPath('data.user.username', 'alice');
        $token = $login->json('data.access_token');

        $me = $this->getJson('/api/auth/me', $this->authHeaders($token));
        $me->assertOk()->assertJsonPath('data.principal_type', 'user');

        $this->postJson('/api/auth/logout', [], $this->authHeaders($token))->assertOk();
        $this->getJson('/api/auth/me', $this->authHeaders($token))->assertStatus(401);
    }

    public function test_login_failure(): void
    {
        $this->postJson('/api/auth/login', ['username' => 'nope', 'password' => 'wrong'])->assertStatus(401);
    }

    public function test_lockout_after_threshold(): void
    {
        $r = Role::where('name', 'administrator')->first();
        User::create(['username' => 'bob', 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $threshold = (int) config('meridian.auth.lockout_threshold');
        for ($i = 0; $i < $threshold; $i++) {
            $this->postJson('/api/auth/login', ['username' => 'bob', 'password' => 'wrong'])->assertStatus(401);
        }
        // Now even correct password should fail because account locked
        $resp = $this->postJson('/api/auth/login', ['username' => 'bob', 'password' => 'Password-12345']);
        $resp->assertStatus(401);
    }

    public function test_logout_all_revokes_all_tokens(): void
    {
        ['token' => $t1, 'user' => $u] = $this->makeUser();
        $login2 = $this->postJson('/api/auth/login', ['username' => $u->username, 'password' => 'SuperSecret-12345']);
        $t2 = $login2->json('data.access_token');

        $this->postJson('/api/auth/logout-all', [], $this->authHeaders($t1))->assertOk();
        $this->getJson('/api/auth/me', $this->authHeaders($t1))->assertStatus(401);
        $this->getJson('/api/auth/me', $this->authHeaders($t2))->assertStatus(401);
    }

    public function test_request_id_echoed(): void
    {
        $r = $this->postJson('/api/auth/login', ['username' => 'x', 'password' => 'y'], ['X-Request-Id' => 'rid-12345678']);
        $this->assertSame('rid-12345678', $r->headers->get('X-Request-Id'));
        $this->assertSame('rid-12345678', $r->json('meta.request_id'));
    }
}
