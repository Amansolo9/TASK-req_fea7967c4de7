<?php

namespace App\Services\Results;

use App\Models\ResultEntry;
use App\Models\ResultOutlierFlag;
use Illuminate\Support\Facades\DB;

class OutlierDetector
{
    public function evaluate(ResultEntry $entry): ?ResultOutlierFlag
    {
        $threshold = (float) config('meridian.results.outlier_z_threshold');
        if ($entry->normalized_value === null) return null;

        // Reference population: same code+normalized_unit, last 365 days, finalized only.
        $stats = DB::table('result_entries')
            ->where('code', $entry->code)
            ->where('normalized_unit', $entry->normalized_unit)
            ->where('state', 'finalized')
            ->where('observed_at', '>=', now()->subDays(365))
            ->selectRaw('AVG(normalized_value) as mean, STDDEV_SAMP(normalized_value) as sd, COUNT(*) as n')
            ->first();

        if (!$stats || (int) $stats->n < 30 || !$stats->sd || $stats->sd <= 0) {
            // Insufficient population: do not flag.
            return null;
        }

        $z = ($entry->normalized_value - (float) $stats->mean) / (float) $stats->sd;
        if (abs($z) >= $threshold) {
            return ResultOutlierFlag::create([
                'result_entry_id' => $entry->id,
                'z_score' => $z,
                'threshold_used' => $threshold,
                'flagged_at' => now(),
            ]);
        }
        return null;
    }
}
