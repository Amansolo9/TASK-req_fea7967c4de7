<?php

namespace App\Services\Behavior;

use App\Models\BehaviorEvent;
use App\Models\InterestTag;
use App\Models\PreferenceVector;
use App\Models\Song;
use Illuminate\Support\Facades\DB;

class PreferenceModelService
{
    public function recompute(int $userId): void
    {
        $halfLifeDays = (float) config('meridian.behavior.decay_halflife_days');
        $weights = (array) config('meridian.behavior.event_weights');
        $lambda = log(2) / $halfLifeDays;

        // Pull recent events; cap window to ~6 half-lives for efficiency
        $since = now()->subDays((int) ($halfLifeDays * 6));
        $events = BehaviorEvent::where('user_id', $userId)
            ->where('created_at', '>=', $since)
            ->get();

        $tagScores = [];
        $artistScores = [];
        $now = now();

        foreach ($events as $ev) {
            $w = (float) ($weights[$ev->event_type] ?? 0.1);
            $ageDays = $now->diffInSeconds($ev->created_at) / 86400.0;
            $decay = exp(-$lambda * $ageDays);
            $contribution = $w * $decay;

            if ($ev->target_type === 'song' && $ev->target_id) {
                $song = Song::find($ev->target_id);
                if ($song) {
                    $artistScores[$song->artist] = ($artistScores[$song->artist] ?? 0) + $contribution;
                    foreach ($song->tags as $tag) {
                        $tagScores[$tag->token] = ($tagScores[$tag->token] ?? 0) + $contribution;
                    }
                }
            }
        }

        DB::transaction(function () use ($userId, $tagScores, $artistScores) {
            DB::table('interest_tags')->where('user_id', $userId)->delete();
            $rows = [];
            foreach ($tagScores as $tag => $score) {
                $rows[] = ['user_id' => $userId, 'tag' => $tag, 'score' => $score, 'updated_at' => now()];
            }
            if ($rows) DB::table('interest_tags')->insert($rows);

            PreferenceVector::updateOrCreate(
                ['user_id' => $userId],
                ['vector_blob' => ['tags' => $tagScores, 'artists' => $artistScores], 'updated_at' => now()]
            );
        });
    }
}
