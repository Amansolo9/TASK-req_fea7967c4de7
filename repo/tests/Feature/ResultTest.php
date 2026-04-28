<?php

namespace Tests\Feature;

use App\Models\ResultEntry;
use App\Models\ResultSubject;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ResultTest extends TestCase
{
    public function test_manual_entry_validates_and_finalizes_when_in_range(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $r = $this->postJson('/api/results', [
            'subject_type' => 'patient', 'subject_id' => 1,
            'code' => 'GLU', 'value_raw' => '5.5', 'unit' => 'mmol/l',
            'reference_range' => '3.0-7.0',
            'observed_at' => now()->subMinute()->toIso8601String(),
        ], $h)->assertStatus(201);
        $this->assertSame('validated', $r->json('data.state'));
    }

    public function test_observed_at_future_rejected_with_422(): void
    {
        ['token' => $t] = $this->makeUser();
        $r = $this->postJson('/api/results', [
            'subject_type' => 'patient', 'subject_id' => 1,
            'code' => 'GLU', 'value_raw' => '5.5', 'unit' => 'mmol/l',
            'observed_at' => now()->addMinutes(10)->toIso8601String(),
        ], $this->authHeaders($t));
        $r->assertStatus(422)->assertJsonPath('error.code', 'RESULT_OBSERVED_AT_TOO_FAR_IN_FUTURE');
    }

    public function test_observed_at_within_grace_accepted(): void
    {
        ['token' => $t] = $this->makeUser();
        $r = $this->postJson('/api/results', [
            'subject_type' => 'patient', 'subject_id' => 1,
            'code' => 'GLU', 'value_raw' => '5.5', 'unit' => 'mmol/l',
            'reference_range' => '3.0-7.0',
            'observed_at' => now()->addSeconds(60)->toIso8601String(),
        ], $this->authHeaders($t));
        $r->assertStatus(201);
    }

    public function test_outlier_flagged_and_reviewer_signoff(): void
    {
        ['token' => $t, 'user' => $admin] = $this->makeUser();
        $h = $this->authHeaders($t);

        // Build reference population of 35 finalized entries near 5.5
        $subj = ResultSubject::create(['subject_type' => 'patient', 'subject_id' => 1]);
        for ($i = 0; $i < 35; $i++) {
            ResultEntry::create([
                'subject_ref_id' => $subj->id,
                'code' => 'GLU', 'value_raw' => '5.5',
                'normalized_value' => 5.5 + (mt_rand(-3, 3) / 100.0),
                'unit' => 'mmol/l', 'normalized_unit' => 'mmol/l',
                'observed_at' => now()->subDays(10),
                'entry_method' => 'manual', 'state' => 'finalized',
            ]);
        }

        // Submit far outlier
        $r = $this->postJson('/api/results', [
            'subject_type' => 'patient', 'subject_id' => 1,
            'code' => 'GLU', 'value_raw' => '99', 'unit' => 'mmol/l',
            'observed_at' => now()->subMinute()->toIso8601String(),
        ], $h)->assertStatus(201);
        $this->assertSame('flagged_outlier', $r->json('data.state'));

        $rid = $r->json('data.id');
        $this->postJson("/api/results/$rid/review", ['approve' => true, 'note' => 'verified'], $h)
             ->assertOk()->assertJsonPath('data.state', 'finalized');
    }

    public function test_csv_import(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $csv = "subject_type,subject_id,code,value,unit,reference_range,observed_at\n"
            ."patient,1,GLU,5.4,mmol/l,3.0-7.0,".now()->subMinute()->toIso8601String()."\n"
            ."patient,1,GLU,5.6,mmol/l,3.0-7.0,".now()->subMinute()->toIso8601String()."\n";
        $file = UploadedFile::fake()->createWithContent('r.csv', $csv);
        $r = $this->postJson('/api/results/import-csv', ['file' => $file], $h);
        $r->assertStatus(201);
        $this->assertSame(2, $r->json('data.row_count'));
    }

    public function test_results_list(): void
    {
        ['token' => $t] = $this->makeUser();
        $this->getJson('/api/results', $this->authHeaders($t))->assertOk();
    }
}
