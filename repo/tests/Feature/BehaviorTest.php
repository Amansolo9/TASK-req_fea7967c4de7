<?php

namespace Tests\Feature;

use App\Models\BehaviorEvent;
use Tests\TestCase;

class BehaviorTest extends TestCase
{
    public function test_event_dedupe_in_window(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        $first = $this->postJson('/api/behavior/events', [
            'event_type' => 'click', 'target_type' => 'song', 'target_id' => 42,
        ], $h);
        $first->assertStatus(202)->assertJsonPath('data.accepted', true);

        $dup = $this->postJson('/api/behavior/events', [
            'event_type' => 'click', 'target_type' => 'song', 'target_id' => 42,
        ], $h);
        $dup->assertStatus(200)->assertJsonPath('data.accepted', false);

        $this->assertSame(1, BehaviorEvent::count());
    }

    public function test_invalid_event_type(): void
    {
        ['token' => $t] = $this->makeUser();
        $this->postJson('/api/behavior/events', ['event_type' => 'unknown'], $this->authHeaders($t))->assertStatus(422);
    }

    public function test_timeline_ordering_and_recompute_recommendations(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/behavior/events', [
                'event_type' => 'browse', 'target_type' => 'song', 'target_id' => 1000 + $i,
            ], $h);
        }
        $tl = $this->getJson('/api/behavior/timeline', $h)->assertOk();
        $this->assertGreaterThanOrEqual(3, count($tl->json('data')));

        $this->postJson('/api/behavior/profile/recompute', [], $h)->assertOk();
        $this->getJson('/api/behavior/recommendations', $h)->assertOk();
    }

    public function test_behavior_events_immutable(): void
    {
        ['user' => $u] = $this->makeUser();
        $ev = BehaviorEvent::create([
            'user_id' => $u->id, 'event_type' => 'browse', 'target_type' => 'song', 'target_id' => 1, 'created_at' => now(),
        ]);
        $this->expectException(\RuntimeException::class);
        $ev->delete();
    }
}
