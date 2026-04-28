<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BehaviorPermissionTest extends TestCase
{
    public function test_non_analytics_user_cannot_recompute_or_get_recommendations(): void
    {
        $r = Role::where('name', 'guest')->first();
        $u = User::create(['username' => 'b_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $login = $this->postJson('/api/auth/login', ['username' => $u->username, 'password' => 'Password-12345'])->json('data.access_token');
        $h = $this->authHeaders($login);

        $this->getJson('/api/behavior/timeline', $h)->assertStatus(403);
        $this->postJson('/api/behavior/profile/recompute', [], $h)->assertStatus(403);
        $this->getJson('/api/behavior/recommendations', $h)->assertStatus(403);
    }

    public function test_analytics_role_can_call_recompute_and_recommendations(): void
    {
        ['token' => $t] = $this->makeUser();   // administrator has behavior.analytics.view
        $h = $this->authHeaders($t);
        $this->getJson('/api/behavior/timeline', $h)->assertOk();
        $this->postJson('/api/behavior/profile/recompute', [], $h)->assertOk();
        $this->getJson('/api/behavior/recommendations', $h)->assertOk();
    }
}
