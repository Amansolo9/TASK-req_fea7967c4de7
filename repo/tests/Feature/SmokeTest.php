<?php

namespace Tests\Feature;

use Tests\TestCase;

class SmokeTest extends TestCase
{
    public function test_root_returns_status(): void
    {
        $this->getJson('/')->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_unauthenticated_endpoints_return_401(): void
    {
        foreach (['/api/auth/me', '/api/catalog/songs', '/api/behavior/timeline', '/api/notifications/inbox', '/api/results', '/api/discipline/records'] as $url) {
            $this->getJson($url)->assertStatus(401);
        }
    }

    public function test_envelope_shape(): void
    {
        ['token' => $t] = $this->makeUser();
        $r = $this->getJson('/api/auth/me', $this->authHeaders($t))->assertOk();
        $r->assertJsonStructure(['data', 'meta' => ['request_id'], 'error']);
    }
}
