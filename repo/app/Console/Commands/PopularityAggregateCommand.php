<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PopularityAggregateCommand extends Command
{
    protected $signature = 'meridian:popularity {--days=7}';
    protected $description = 'Recompute popularity_aggregates for last N days';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $weights = (array) config('meridian.behavior.event_weights');
        $caseExpr = collect($weights)->map(fn ($w, $k) => "WHEN '$k' THEN $w")->implode(' ');
        $caseSql = "CASE event_type $caseExpr ELSE 0.1 END";

        DB::transaction(function () use ($days, $caseSql) {
            DB::table('popularity_aggregates')->where('window_days', $days)->delete();
            $rows = DB::table('behavior_events')
                ->where('created_at', '>=', now()->subDays($days))
                ->whereNotNull('target_id')
                ->groupBy('target_type', 'target_id')
                ->selectRaw("target_type, target_id, SUM($caseSql) as score")
                ->get();
            $insert = $rows->map(fn ($r) => [
                'target_type' => $r->target_type,
                'target_id' => $r->target_id,
                'window_days' => $days,
                'score' => (float) $r->score,
                'computed_at' => now(),
            ])->all();
            if ($insert) {
                foreach (array_chunk($insert, 500) as $chunk) {
                    DB::table('popularity_aggregates')->insert($chunk);
                }
            }
        });

        $this->info("popularity aggregated for last $days days");
        return self::SUCCESS;
    }
}
