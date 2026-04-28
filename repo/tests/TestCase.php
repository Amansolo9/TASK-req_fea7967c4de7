<?php

namespace Tests;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
    }

    protected function seedRolesAndPermissions(): void
    {
        $perms = [
            'admin.all', 'catalog.create', 'catalog.update', 'catalog.publish',
            'behavior.ingest', 'behavior.analytics.view',
            'notifications.template.manage', 'notifications.send',
            'discipline.manage', 'results.entry', 'results.review', 'exports.run',
        ];
        $ids = [];
        foreach ($perms as $key) $ids[$key] = Permission::create(['key' => $key])->id;

        $admin = Role::create(['name' => 'administrator']);
        $admin->permissions()->sync(array_values($ids));
        Role::create(['name' => 'guest']);
    }

    protected function makeUser(string $role = 'administrator'): array
    {
        $r = Role::where('name', $role)->first();
        $user = User::create([
            'username' => 'u_'.uniqid(),
            'password_hash' => Hash::make('SuperSecret-12345'),
            'role_id' => $r->id,
            'status' => 'active',
        ]);
        $resp = $this->postJson('/api/auth/login', ['username' => $user->username, 'password' => 'SuperSecret-12345']);
        $resp->assertOk();
        return ['user' => $user, 'token' => $resp->json('data.access_token')];
    }

    protected function authHeaders(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
