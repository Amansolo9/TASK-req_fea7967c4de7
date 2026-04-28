<?php

namespace Tests\Feature;

use App\Models\Song;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    public function test_song_crud_and_lifecycle(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        $create = $this->postJson('/api/catalog/songs', [
            'title' => 'Solar Flare',
            'artist' => 'Astro Crew',
            'duration_seconds' => 180,
            'audio_quality' => 'FLAC_16_44',
            'tags' => ['Rock', 'Indie', 'rock'],
        ], $h)->assertStatus(201);

        $id = $create->json('data.id');
        $this->assertSame('0.1.0', $create->json('data.semantic_version'));
        // tag normalization removes dups + casing
        $this->assertCount(2, $create->json('data.tags'));

        $this->getJson("/api/catalog/songs/$id", $h)->assertOk()->assertJsonPath('data.title', 'Solar Flare');

        $this->putJson("/api/catalog/songs/$id", ['duration_seconds' => 240], $h)->assertOk()->assertJsonPath('data.duration_seconds', 240);

        $publish = $this->postJson("/api/catalog/songs/$id/publish", ['bump' => 'minor'], $h)->assertOk();
        $this->assertSame('published', $publish->json('data.publish_state'));
        $this->assertSame('0.2.0', $publish->json('data.semantic_version'));

        $unpub = $this->postJson("/api/catalog/songs/$id/unpublish", [], $h)->assertOk();
        $this->assertSame('unpublished', $unpub->json('data.publish_state'));
    }

    public function test_song_validation_rejects_oversized_metadata(): void
    {
        ['token' => $t] = $this->makeUser();
        $this->postJson('/api/catalog/songs', [
            'title' => str_repeat('x', 201),
            'artist' => 'A',
            'duration_seconds' => 8000,           // > 7200
            'audio_quality' => 'BAD_FORMAT',
        ], $this->authHeaders($t))->assertStatus(422);
    }

    public function test_search_deterministic_pagination(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        for ($i = 1; $i <= 25; $i++) {
            Song::create([
                'title' => 'Track '.str_pad($i, 2, '0', STR_PAD_LEFT),
                'artist' => 'Same Artist',
                'duration_seconds' => 100 + $i,
                'audio_quality' => 'MP3_320',
                'publish_state' => 'published',
                'semantic_version' => '1.0.0',
                'updated_at' => now()->subSeconds($i),
            ]);
        }
        $page1 = $this->getJson('/api/catalog/songs?artist=Same%20Artist&sort=title&dir=asc&page=1&per_page=10', $h);
        $page2 = $this->getJson('/api/catalog/songs?artist=Same%20Artist&sort=title&dir=asc&page=2&per_page=10', $h);
        $page1Again = $this->getJson('/api/catalog/songs?artist=Same%20Artist&sort=title&dir=asc&page=1&per_page=10', $h);

        $this->assertSame($page1->json('data.data'), $page1Again->json('data.data'));
        $this->assertNotEquals(
            collect($page1->json('data.data'))->pluck('id')->all(),
            collect($page2->json('data.data'))->pluck('id')->all()
        );
        $this->assertSame(25, $page1->json('data.total'));
    }
}
