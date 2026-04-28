<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Playlist;
use Tests\TestCase;

class CatalogSearchParityTest extends TestCase
{
    public function test_album_filters_and_pagination_deterministic(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        for ($i = 1; $i <= 12; $i++) {
            Album::create([
                'title' => 'AlbumX'.$i, 'artist' => 'Same Artist',
                'duration_seconds' => 1000 + $i,
                'audio_quality' => 'MP3_320',
                'publish_state' => 'published', 'semantic_version' => '1.0.0',
            ]);
        }
        $p1 = $this->getJson('/api/catalog/albums?artist=Same%20Artist&sort=title&dir=asc&page=1&per_page=5', $h);
        $p2 = $this->getJson('/api/catalog/albums?artist=Same%20Artist&sort=title&dir=asc&page=2&per_page=5', $h);
        $p1Again = $this->getJson('/api/catalog/albums?artist=Same%20Artist&sort=title&dir=asc&page=1&per_page=5', $h);
        $this->assertSame($p1->json('data.data'), $p1Again->json('data.data'));
        $this->assertNotEquals(
            collect($p1->json('data.data'))->pluck('id')->all(),
            collect($p2->json('data.data'))->pluck('id')->all()
        );
        $this->assertSame(12, $p1->json('data.total'));
    }

    public function test_album_duration_range_filter(): void
    {
        ['token' => $t] = $this->makeUser();
        Album::create(['title' => 'T1', 'artist' => 'X', 'duration_seconds' => 100, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);
        Album::create(['title' => 'T2', 'artist' => 'X', 'duration_seconds' => 500, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);
        Album::create(['title' => 'T3', 'artist' => 'X', 'duration_seconds' => 7000, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);
        $r = $this->getJson('/api/catalog/albums?duration_min=200&duration_max=1000', $this->authHeaders($t))->assertOk();
        $titles = collect($r->json('data.data'))->pluck('title')->all();
        $this->assertContains('T2', $titles);
        $this->assertNotContains('T1', $titles);
        $this->assertNotContains('T3', $titles);
    }

    public function test_playlist_filters_and_keyword(): void
    {
        ['token' => $t] = $this->makeUser();
        Playlist::create(['title' => 'Mix Alpha', 'artist' => 'C1', 'duration_seconds' => 1200, 'audio_quality' => 'MP3_320', 'publish_state' => 'published', 'semantic_version' => '1.0.0']);
        Playlist::create(['title' => 'Other', 'artist' => 'C2', 'duration_seconds' => 800, 'audio_quality' => 'MP3_320', 'publish_state' => 'draft', 'semantic_version' => '1.0.0']);
        $r = $this->getJson('/api/catalog/playlists?keyword=Alpha&publish_state=published', $this->authHeaders($t))->assertOk();
        $this->assertCount(1, $r->json('data.data'));
        $this->assertSame('Mix Alpha', $r->json('data.data.0.title'));
    }
}
