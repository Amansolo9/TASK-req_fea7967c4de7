<?php

namespace App\Services\Behavior;

use App\Models\InterestTag;
use App\Models\PopularityAggregate;
use App\Models\PreferenceVector;
use App\Models\Song;
use Illuminate\Support\Facades\DB;

class RecommendationService
{
    public function recommendFor(int $userId, int $limit = 20): array
    {
        $tags = InterestTag::where('user_id', $userId)->orderByDesc('score')->limit(20)->pluck('tag')->all();
        $vector = PreferenceVector::where('user_id', $userId)->first();
        $artists = $vector ? array_keys((array) ($vector->vector_blob['artists'] ?? [])) : [];
        $artistScores = $vector ? (array) ($vector->vector_blob['artists'] ?? []) : [];

        if (empty($tags) && empty($artists)) {
            return $this->coldStart($limit);
        }

        // Tag-similarity score (count of overlapping tags) per published song.
        $tagOverlap = collect();
        if (!empty($tags)) {
            $tagOverlap = DB::table('songs')
                ->join('song_tags', 'songs.id', '=', 'song_tags.song_id')
                ->join('catalog_tags', 'catalog_tags.id', '=', 'song_tags.tag_id')
                ->where('songs.publish_state', 'published')
                ->whereIn('catalog_tags.token', $tags)
                ->groupBy('songs.id', 'songs.title', 'songs.artist')
                ->selectRaw('songs.id as song_id, songs.title, songs.artist, COUNT(*) as overlap')
                ->get()
                ->keyBy('song_id');
        }

        // Artist-similarity score: any published song by an artist the user has affinity for.
        $artistMatches = collect();
        if (!empty($artists)) {
            $artistMatches = DB::table('songs')
                ->where('publish_state', 'published')
                ->whereIn('artist', $artists)
                ->select('id as song_id', 'title', 'artist')
                ->get()
                ->keyBy('song_id');
        }

        // Merge: combined_score = tag_overlap + artist_score_for_song's artist (weighted)
        $combined = [];
        foreach ($tagOverlap as $songId => $row) {
            $combined[$songId] = [
                'id' => (int) $row->song_id,
                'title' => $row->title,
                'artist' => $row->artist,
                'tag_overlap' => (float) $row->overlap,
                'artist_score' => (float) ($artistScores[$row->artist] ?? 0),
            ];
        }
        foreach ($artistMatches as $songId => $row) {
            if (!isset($combined[$songId])) {
                $combined[$songId] = [
                    'id' => (int) $row->song_id,
                    'title' => $row->title,
                    'artist' => $row->artist,
                    'tag_overlap' => 0.0,
                    'artist_score' => (float) ($artistScores[$row->artist] ?? 0),
                ];
            } else {
                $combined[$songId]['artist_score'] = (float) ($artistScores[$row->artist] ?? 0);
            }
        }

        $list = array_map(function ($r) {
            $r['score'] = $r['tag_overlap'] + $r['artist_score'];
            return $r;
        }, array_values($combined));

        // deterministic order: score desc, id asc
        usort($list, fn ($a, $b) => [$b['score'], $a['id']] <=> [$a['score'], $b['id']]);
        return array_slice($list, 0, $limit);
    }

    public function coldStart(int $limit): array
    {
        $top = PopularityAggregate::where('window_days', 7)
            ->where('target_type', 'song')
            ->orderByDesc('score')
            ->orderBy('target_id')
            ->limit($limit)
            ->get();

        if ($top->isEmpty()) {
            return Song::where('publish_state', 'published')
                ->orderByDesc('updated_at')->orderBy('id')
                ->limit($limit)->get(['id', 'title', 'artist'])->toArray();
        }
        return $top->toArray();
    }
}
