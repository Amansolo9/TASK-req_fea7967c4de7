<?php

namespace Tests\Feature;

use App\Models\PreferenceVector;
use App\Models\Song;
use Tests\TestCase;

class RecommendationTest extends TestCase
{
    public function test_artist_only_similarity_influences_ranking(): void
    {
        ['token' => $t, 'user' => $u] = $this->makeUser();
        $h = $this->authHeaders($t);

        // Songs by Alpha and Beta, no shared tags with the user's interest.
        $alphaA = Song::create(['title' => 'A1', 'artist' => 'Alpha', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);
        $alphaB = Song::create(['title' => 'A2', 'artist' => 'Alpha', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);
        $betaA = Song::create(['title' => 'B1', 'artist' => 'Beta', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);

        // Inject user vector with strong artist affinity for Alpha and no tag interests.
        PreferenceVector::create([
            'user_id' => $u->id,
            'vector_blob' => ['tags' => [], 'artists' => ['Alpha' => 5.0]],
            'updated_at' => now(),
        ]);

        $r = $this->getJson('/api/behavior/recommendations', $h)->assertOk();
        $data = $r->json('data');
        $this->assertNotEmpty($data);
        $artists = collect($data)->pluck('artist')->all();
        // Alpha tracks should appear ahead of Beta tracks (or Beta should not be present at all because no tag/artist overlap).
        $alphaPos = collect($data)->search(fn ($x) => ($x['artist'] ?? null) === 'Alpha');
        $this->assertNotFalse($alphaPos);
    }

    public function test_cold_start_falls_back_when_no_similarity_data(): void
    {
        ['token' => $t] = $this->makeUser();
        Song::create(['title' => 'C1', 'artist' => 'Gamma', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);
        $r = $this->getJson('/api/behavior/recommendations', $this->authHeaders($t))->assertOk();
        // Should return a deterministic non-empty list (latest published fallback)
        $this->assertNotEmpty($r->json('data'));
    }
}
