<?php

namespace Tests\Feature;

use App\Models\BehaviorEvent;
use App\Support\FieldMasker;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaskingTest extends TestCase
{
    public function test_field_masker_masks_listed_keys_and_passes_through_others(): void
    {
        $masker = new FieldMasker;
        $out = $masker->maskArray([
            'username' => 'alice',
            'user_id' => 42,
            'subject_id' => 99,
            'recipient_user_id' => 7,
            'event_type' => 'browse',     // not masked
            'target_id' => 1,             // not masked
            'rendered_body' => 'hello',   // not masked
            'token_ref' => 'abc',
        ]);

        foreach (['username', 'user_id', 'subject_id', 'recipient_user_id', 'token_ref'] as $k) {
            $this->assertStringStartsWith('MASK:', (string) $out[$k], "expected $k to be masked");
        }
        $this->assertSame('browse', $out['event_type']);
        $this->assertSame(1, $out['target_id']);
        $this->assertSame('hello', $out['rendered_body']);
    }

    public function test_export_masks_user_and_subject_identifiers(): void
    {
        ['token' => $t, 'user' => $u] = $this->makeUser();
        $h = $this->authHeaders($t);

        BehaviorEvent::create([
            'user_id' => $u->id, 'event_type' => 'browse',
            'target_type' => 'song', 'target_id' => 1, 'created_at' => now(),
        ]);

        $r = $this->postJson('/api/exports', ['export_type' => 'behavior_timeline'], $h)->assertOk();
        $path = $r->json('data.file_path');
        $this->assertNotEmpty($path);

        $contents = Storage::disk('local')->get($path);
        $this->assertNotEmpty($contents);
        $decoded = json_decode($contents, true);
        $this->assertNotEmpty($decoded);

        // user_id must be masked
        $first = $decoded[0];
        $this->assertStringStartsWith('MASK:', (string) $first['user_id']);
        // event_type (non-sensitive) is passed through
        $this->assertSame('browse', $first['event_type']);
    }
}
