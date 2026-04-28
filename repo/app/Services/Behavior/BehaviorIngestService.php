<?php

namespace App\Services\Behavior;

use App\Models\BehaviorEvent;
use Illuminate\Support\Facades\DB;

class BehaviorIngestService
{
    public function ingest(int $userId, string $eventType, ?string $targetType, ?int $targetId, ?array $payload = null): array
    {
        $allowed = (array) config('meridian.behavior.event_types');
        if (!in_array($eventType, $allowed, true)) {
            throw new \InvalidArgumentException("event_type not allowed: $eventType");
        }
        $window = (int) config('meridian.behavior.dedupe_window_seconds');
        $now = now();
        $bucket = (int) floor($now->timestamp / $window);

        $type = $targetType ?: 'unknown';
        return DB::transaction(function () use ($userId, $eventType, $type, $targetId, $payload, $bucket, $now) {
            $inserted = DB::table('behavior_event_dedupe_keys')->insertOrIgnore([[
                'user_id' => $userId,
                'event_type' => $eventType,
                'target_type' => $type,
                'target_id' => $targetId ?? 0,
                'window_bucket' => $bucket,
                'created_at' => $now,
            ]]);
            if ($inserted === 0) {
                return ['accepted' => false, 'reason' => 'duplicate_in_window'];
            }
            $event = BehaviorEvent::create([
                'user_id' => $userId,
                'event_type' => $eventType,
                'target_type' => $type,
                'target_id' => $targetId,
                'payload_blob' => $payload,
                'created_at' => $now,
            ]);
            return ['accepted' => true, 'event_id' => $event->id];
        });
    }
}
