<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Centralized application of resolved data scopes onto Eloquent queries.
 *
 * A scope set is `['campus_org' => [...], 'subject' => [...], 'time_range' => [...]]`.
 * Empty or absent dimensions mean "no restriction on this dimension."
 *
 * Convention for fields used by callers:
 *  - 'subject_field' => column holding subject id (e.g. 'subject_user_id')
 *  - 'campus_field' => column holding campus/org id (or null if the resource has none)
 *  - 'time_field' => column holding the dominant timestamp (e.g. 'created_at', 'observed_at')
 */
class ScopedAccess
{
    public static function fromRequest(Request $request): array
    {
        $scope = $request->attributes->get('data_scope');
        return is_array($scope) ? $scope : ['campus_org' => [], 'subject' => [], 'time_range' => []];
    }

    public static function applyTo(Builder $query, array $scope, array $opts): Builder
    {
        $subjects = $scope['subject'] ?? [];
        $campuses = $scope['campus_org'] ?? [];
        $timeRanges = $scope['time_range'] ?? [];

        if (!empty($subjects) && !empty($opts['subject_field'])) {
            $query->whereIn($opts['subject_field'], $subjects);
        }
        if (!empty($campuses) && !empty($opts['campus_field'])) {
            $query->whereIn($opts['campus_field'], $campuses);
        }
        if (!empty($timeRanges) && !empty($opts['time_field'])) {
            // each entry is a JSON {"from":"...","to":"..."} or a "from..to" string;
            // any matching range is acceptable (OR across ranges).
            $query->where(function ($q) use ($timeRanges, $opts) {
                foreach ($timeRanges as $r) {
                    [$from, $to] = self::parseRange($r);
                    if ($from || $to) {
                        $q->orWhere(function ($w) use ($from, $to, $opts) {
                            if ($from) $w->where($opts['time_field'], '>=', $from);
                            if ($to) $w->where($opts['time_field'], '<=', $to);
                        });
                    }
                }
            });
        }
        return $query;
    }

    /** Authorize that a single record matches the given scope. Returns true if allowed. */
    public static function permits(array $scope, array $record, array $opts): bool
    {
        $subjects = $scope['subject'] ?? [];
        $campuses = $scope['campus_org'] ?? [];
        $timeRanges = $scope['time_range'] ?? [];

        if (!empty($subjects) && !empty($opts['subject_field'])) {
            $val = $record[$opts['subject_field']] ?? null;
            if ($val === null || !in_array((string) $val, array_map('strval', $subjects), true)) return false;
        }
        if (!empty($campuses) && !empty($opts['campus_field'])) {
            $val = $record[$opts['campus_field']] ?? null;
            if ($val === null || !in_array((string) $val, array_map('strval', $campuses), true)) return false;
        }
        if (!empty($timeRanges) && !empty($opts['time_field'])) {
            $ts = $record[$opts['time_field']] ?? null;
            if (!$ts) return false;
            $when = \Carbon\Carbon::parse($ts);
            $matchAny = false;
            foreach ($timeRanges as $r) {
                [$from, $to] = self::parseRange($r);
                if ($from && $when->lt(\Carbon\Carbon::parse($from))) continue;
                if ($to && $when->gt(\Carbon\Carbon::parse($to))) continue;
                $matchAny = true;
                break;
            }
            if (!$matchAny) return false;
        }
        return true;
    }

    private static function parseRange($raw): array
    {
        if (is_array($raw)) return [$raw['from'] ?? null, $raw['to'] ?? null];
        if (!is_string($raw)) return [null, null];
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) return [$decoded['from'] ?? null, $decoded['to'] ?? null];
        if (str_contains($raw, '..')) {
            [$a, $b] = explode('..', $raw, 2);
            return [trim($a) ?: null, trim($b) ?: null];
        }
        return [null, null];
    }
}
