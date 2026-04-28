<?php

namespace Tests\Feature;

use App\Models\BehaviorEvent;
use Tests\TestCase;

class BehaviorDedupeTest extends TestCase
{
    public function test_same_user_event_target_id_but_different_target_type_creates_distinct_events(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $this->postJson('/api/behavior/events', ['event_type' => 'click', 'target_type' => 'song', 'target_id' => 42], $h)->assertStatus(202);
        $r = $this->postJson('/api/behavior/events', ['event_type' => 'click', 'target_type' => 'album', 'target_id' => 42], $h);
        $r->assertStatus(202)->assertJsonPath('data.accepted', true);
        $this->assertSame(2, BehaviorEvent::count());
    }

    public function test_same_user_event_target_type_id_within_window_dedupes(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $this->postJson('/api/behavior/events', ['event_type' => 'click', 'target_type' => 'song', 'target_id' => 7], $h)->assertStatus(202);
        $r = $this->postJson('/api/behavior/events', ['event_type' => 'click', 'target_type' => 'song', 'target_id' => 7], $h);
        $r->assertStatus(200)->assertJsonPath('data.accepted', false);
        $this->assertSame(1, BehaviorEvent::count());
    }
}
