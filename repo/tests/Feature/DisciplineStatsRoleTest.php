<?php

namespace Tests\Feature;

use App\Models\DataScope;
use App\Models\DisciplinaryRecord;
use App\Models\DisciplinaryType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DisciplineStatsRoleTest extends TestCase
{
    private function makeRole(string $name): Role
    {
        return Role::firstOrCreate(['name' => $name]);
    }

    private function makeSubject(string $roleName): User
    {
        $r = $this->makeRole($roleName);
        return User::create([
            'username' => 'sub_'.uniqid(),
            'password_hash' => Hash::make('Password-12345'),
            'role_id' => $r->id,
            'status' => 'active',
        ]);
    }

    private function makeRec(User $subject, DisciplinaryType $type, string $status, $createdAt = null): DisciplinaryRecord
    {
        $rec = DisciplinaryRecord::create([
            'subject_user_id' => $subject->id,
            'type_id' => $type->id,
            'status' => $status,
            'expires_at' => now()->addDays(30),
        ]);
        if ($createdAt) {
            DB::table('disciplinary_records')->where('id', $rec->id)->update([
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
        return $rec;
    }

    public function test_stats_groups_by_role_category_and_status(): void
    {
        $instructor = $this->makeSubject('instructor');
        $student1 = $this->makeSubject('student');
        $student2 = $this->makeSubject('student');

        $penalty = DisciplinaryType::create(['name' => 'Late_'.uniqid(), 'category' => 'penalty', 'default_expiration_days' => 365]);
        $reward  = DisciplinaryType::create(['name' => 'Star_'.uniqid(), 'category' => 'reward',  'default_expiration_days' => 365]);

        $this->makeRec($instructor, $penalty, 'active');
        $this->makeRec($student1,   $penalty, 'active');
        $this->makeRec($student2,   $penalty, 'active');
        $this->makeRec($student1,   $penalty, 'cleared');
        $this->makeRec($student1,   $reward,  'active');

        ['token' => $t] = $this->makeUser();
        $resp = $this->getJson('/api/discipline/stats', $this->authHeaders($t))->assertOk();

        $groups = $resp->json('data.groups');
        $this->assertIsArray($groups);
        $this->assertNotEmpty($groups);
        foreach ($groups as $g) {
            $this->assertArrayHasKey('role', $g);
            $this->assertArrayHasKey('category', $g);
            $this->assertArrayHasKey('status', $g);
            $this->assertArrayHasKey('count', $g);
        }

        $find = function (string $role, string $cat, string $status) use ($groups) {
            foreach ($groups as $g) {
                if ($g['role'] === $role && $g['category'] === $cat && $g['status'] === $status) return $g['count'];
            }
            return null;
        };

        $this->assertSame(1, $find('instructor', 'penalty', 'active'));
        $this->assertSame(2, $find('student', 'penalty', 'active'));
        $this->assertSame(1, $find('student', 'penalty', 'cleared'));
        $this->assertSame(1, $find('student', 'reward', 'active'));
    }

    public function test_stats_period_filter_excludes_out_of_period_records(): void
    {
        $student = $this->makeSubject('student');
        $type = DisciplinaryType::create(['name' => 'P_'.uniqid(), 'category' => 'penalty', 'default_expiration_days' => 365]);

        $this->makeRec($student, $type, 'active', now()->subDays(10));
        $this->makeRec($student, $type, 'active', now()->subDays(60));   // out of period

        ['token' => $t] = $this->makeUser();
        $from = now()->subDays(30)->toDateString();
        $to = now()->addDay()->toDateString();
        $resp = $this->getJson("/api/discipline/stats?from=$from&to=$to", $this->authHeaders($t))->assertOk();

        $groups = $resp->json('data.groups');
        $total = array_sum(array_column($groups, 'count'));
        $this->assertSame(1, $total);
        $this->assertSame($from, $resp->json('data.period.from'));
        $this->assertSame($to, $resp->json('data.period.to'));
    }

    public function test_stats_category_filter_is_preserved(): void
    {
        $student = $this->makeSubject('student');
        $penalty = DisciplinaryType::create(['name' => 'P_'.uniqid(), 'category' => 'penalty', 'default_expiration_days' => 365]);
        $reward  = DisciplinaryType::create(['name' => 'R_'.uniqid(), 'category' => 'reward',  'default_expiration_days' => 365]);
        $this->makeRec($student, $penalty, 'active');
        $this->makeRec($student, $reward, 'active');

        ['token' => $t] = $this->makeUser();
        $resp = $this->getJson('/api/discipline/stats?category=penalty', $this->authHeaders($t))->assertOk();
        foreach ($resp->json('data.groups') as $g) {
            $this->assertSame('penalty', $g['category']);
        }
    }

    public function test_stats_status_filter_is_preserved(): void
    {
        $student = $this->makeSubject('student');
        $type = DisciplinaryType::create(['name' => 'P_'.uniqid(), 'category' => 'penalty', 'default_expiration_days' => 365]);
        $this->makeRec($student, $type, 'active');
        $this->makeRec($student, $type, 'cleared');

        ['token' => $t] = $this->makeUser();
        $resp = $this->getJson('/api/discipline/stats?status=cleared', $this->authHeaders($t))->assertOk();
        foreach ($resp->json('data.groups') as $g) {
            $this->assertSame('cleared', $g['status']);
        }
    }

    public function test_stats_are_filtered_by_data_scope(): void
    {
        $instructor = $this->makeSubject('instructor');
        $student = $this->makeSubject('student');
        $type = DisciplinaryType::create(['name' => 'P_'.uniqid(), 'category' => 'penalty', 'default_expiration_days' => 365]);

        $this->makeRec($instructor, $type, 'active');
        $this->makeRec($student, $type, 'active');

        // scoped admin: only sees instructor
        $scopedRole = Role::where('name', 'administrator')->first();
        $u = User::create([
            'username' => 'sc_'.uniqid(),
            'password_hash' => Hash::make('Password-12345'),
            'role_id' => $scopedRole->id,
            'status' => 'active',
        ]);
        DataScope::create(['principal_type' => 'user', 'principal_id' => $u->id, 'subject_scope' => (string) $instructor->id]);
        $login = $this->postJson('/api/auth/login', ['username' => $u->username, 'password' => 'Password-12345'])->assertOk();
        $token = $login->json('data.access_token');

        $resp = $this->getJson('/api/discipline/stats', $this->authHeaders($token))->assertOk();
        $groups = $resp->json('data.groups');

        $roles = array_unique(array_column($groups, 'role'));
        $this->assertSame(['instructor'], array_values($roles));
        $this->assertSame(1, array_sum(array_column($groups, 'count')));
    }
}
