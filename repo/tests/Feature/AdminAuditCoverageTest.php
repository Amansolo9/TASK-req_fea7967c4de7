<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use Tests\TestCase;

class AdminAuditCoverageTest extends TestCase
{
    public function test_every_admin_route_writes_an_audit_entry(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        $startId = AuditEntry::max('id') ?? 0;

        // Hit each admin route once.
        $this->postJson('/api/admin/users', ['username' => 'au_'.uniqid(), 'password' => 'SuperSecret-12345'], $h)->assertStatus(201);
        $sa = $this->postJson('/api/admin/service-accounts', ['name' => 'ac_'.uniqid()], $h)->assertStatus(201)->json('data');
        $this->postJson('/api/admin/service-accounts/'.$sa['id'].'/rotate', [], $h)->assertOk();
        $this->getJson('/api/admin/audit', $h)->assertOk();
        $this->getJson('/api/admin/backups', $h)->assertOk();
        $this->getJson('/api/admin/permissions', $h)->assertOk();

        $rows = AuditEntry::where('id', '>', $startId)->get();
        $actions = $rows->pluck('action')->all();
        // route-layer audit covers every method+path
        $this->assertGreaterThanOrEqual(6, $rows->count());
        // request_id is captured
        foreach ($rows as $r) $this->assertNotNull($r->request_id);
        // a sample of paths must be present
        $this->assertTrue(collect($actions)->contains(fn ($a) => str_contains($a, 'admin/users')));
        $this->assertTrue(collect($actions)->contains(fn ($a) => str_contains($a, 'admin/audit')));
        $this->assertTrue(collect($actions)->contains(fn ($a) => str_contains($a, 'admin/backups')));
        $this->assertTrue(collect($actions)->contains(fn ($a) => str_contains($a, 'admin/permissions')));
        $this->assertTrue(collect($actions)->contains(fn ($a) => str_contains($a, 'admin/service-accounts')));
    }
}
