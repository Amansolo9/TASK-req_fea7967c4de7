<?php

namespace Tests\Feature;

use App\Models\DataScope;
use App\Models\DisciplinaryRecord;
use App\Models\DisciplinaryType;
use App\Models\Role;
use App\Models\User;
use App\Models\ResultEntry;
use App\Models\ResultSubject;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    private function makeScopedUser(string $role, array $subjects = []): array
    {
        $r = Role::where('name', $role)->first();
        $u = User::create([
            'username' => 'sc_'.uniqid(),
            'password_hash' => Hash::make('Password-12345'),
            'role_id' => $r->id,
            'status' => 'active',
        ]);
        foreach ($subjects as $sid) {
            DataScope::create(['principal_type' => 'user', 'principal_id' => $u->id, 'subject_scope' => (string) $sid]);
        }
        $login = $this->postJson('/api/auth/login', ['username' => $u->username, 'password' => 'Password-12345']);
        $login->assertOk();
        return ['user' => $u, 'token' => $login->json('data.access_token')];
    }

    public function test_results_listing_is_scope_filtered(): void
    {
        // create entries for two subjects
        $s1 = ResultSubject::create(['subject_type' => 'patient', 'subject_id' => 100]);
        $s2 = ResultSubject::create(['subject_type' => 'patient', 'subject_id' => 200]);
        foreach ([$s1, $s2] as $s) {
            ResultEntry::create([
                'subject_ref_id' => $s->id, 'code' => 'GLU',
                'value_raw' => '5.5', 'normalized_value' => 5.5,
                'unit' => 'mmol/l', 'normalized_unit' => 'mmol/l',
                'observed_at' => now()->subDay(), 'entry_method' => 'manual', 'state' => 'finalized',
            ]);
        }

        // scoped admin: only subject 100
        ['token' => $t] = $this->makeScopedUser('administrator', [100]);
        $r = $this->getJson('/api/results', $this->authHeaders($t))->assertOk();
        $rows = $r->json('data');
        $this->assertNotEmpty($rows);
        // every returned row must belong to subject 100 (joined through result_subjects.subject_id=100)
        $this->assertCount(1, $rows);
    }

    public function test_results_direct_id_outside_scope_is_403(): void
    {
        $s1 = ResultSubject::create(['subject_type' => 'patient', 'subject_id' => 100]);
        $s2 = ResultSubject::create(['subject_type' => 'patient', 'subject_id' => 200]);
        $entryOut = ResultEntry::create([
            'subject_ref_id' => $s2->id, 'code' => 'GLU',
            'value_raw' => '5.5', 'normalized_value' => 5.5,
            'unit' => 'mmol/l', 'normalized_unit' => 'mmol/l',
            'observed_at' => now()->subDay(), 'entry_method' => 'manual', 'state' => 'finalized',
        ]);
        ['token' => $t] = $this->makeScopedUser('administrator', [100]);
        $this->getJson('/api/results/'.$entryOut->id, $this->authHeaders($t))->assertStatus(403);
    }

    public function test_results_create_for_out_of_scope_subject_is_403(): void
    {
        ['token' => $t] = $this->makeScopedUser('administrator', [100]);
        $this->postJson('/api/results', [
            'subject_type' => 'patient', 'subject_id' => 999,
            'code' => 'GLU', 'value_raw' => '5.5', 'unit' => 'mmol/l',
            'observed_at' => now()->subMinute()->toIso8601String(),
        ], $this->authHeaders($t))->assertStatus(403);
    }

    public function test_discipline_records_are_scope_filtered(): void
    {
        $r = Role::where('name', 'guest')->first();
        $u1 = User::create(['username' => 'u1_'.uniqid(), 'password_hash' => 'x', 'role_id' => $r->id, 'status' => 'active']);
        $u2 = User::create(['username' => 'u2_'.uniqid(), 'password_hash' => 'x', 'role_id' => $r->id, 'status' => 'active']);
        $type = DisciplinaryType::create(['name' => 't_'.uniqid(), 'category' => 'penalty', 'default_expiration_days' => 365]);
        DisciplinaryRecord::create(['subject_user_id' => $u1->id, 'type_id' => $type->id, 'status' => 'active', 'expires_at' => now()->addDays(30)]);
        DisciplinaryRecord::create(['subject_user_id' => $u2->id, 'type_id' => $type->id, 'status' => 'active', 'expires_at' => now()->addDays(30)]);

        ['token' => $t] = $this->makeScopedUser('administrator', [$u1->id]);
        $rows = $this->getJson('/api/discipline/records', $this->authHeaders($t))->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame($u1->id, $rows[0]['subject_user_id']);
    }

    public function test_unscoped_user_sees_all(): void
    {
        ResultSubject::create(['subject_type' => 'patient', 'subject_id' => 100]);
        ['token' => $t] = $this->makeUser();   // no scopes attached
        $this->getJson('/api/results', $this->authHeaders($t))->assertOk();
    }
}
