<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DisciplineTest extends TestCase
{
    public function test_create_type_record_transition_stats(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        $r = Role::where('name', 'guest')->first();
        $subject = User::create(['username' => 'subj', 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);

        $type = $this->postJson('/api/discipline/types', ['name' => 'Late', 'category' => 'penalty'], $h)->assertStatus(201);

        $rec = $this->postJson('/api/discipline/records', [
            'subject_user_id' => $subject->id,
            'type_id' => $type->json('data.id'),
            'reason' => 'tardiness',
        ], $h)->assertStatus(201);

        $id = $rec->json('data.id');
        $this->assertSame('active', $rec->json('data.status'));

        $this->postJson("/api/discipline/records/$id/transition", ['status' => 'appealed'], $h)->assertOk()->assertJsonPath('data.status', 'appealed');
        $this->postJson("/api/discipline/records/$id/transition", ['status' => 'cleared'], $h)->assertOk()->assertJsonPath('data.status', 'cleared');
        // cleared is terminal — invalid transition returns 422
        $this->postJson("/api/discipline/records/$id/transition", ['status' => 'active'], $h)->assertStatus(422);

        $this->getJson('/api/discipline/records', $h)->assertOk();
        $this->getJson('/api/discipline/types', $h)->assertOk();
        $this->getJson('/api/discipline/stats', $h)->assertOk();
    }
}
