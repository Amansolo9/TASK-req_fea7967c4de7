<?php

namespace App\Services\Discipline;

use App\Models\DisciplinaryHistory;
use App\Models\DisciplinaryRecord;
use App\Models\DisciplinaryType;
use Illuminate\Support\Facades\DB;

class DisciplineService
{
    private const ALLOWED = [
        'active' => ['appealed', 'cleared', 'expired'],
        'appealed' => ['active', 'cleared', 'rejected'],
        'cleared' => [],
        'expired' => [],
        'rejected' => ['active', 'expired'],
    ];

    public function create(array $data, ?int $actorId): DisciplinaryRecord
    {
        $type = DisciplinaryType::findOrFail($data['type_id']);
        $expDays = $data['expires_in_days'] ?? $type->default_expiration_days
            ?? (int) config('meridian.discipline.default_expiration_days');

        return DB::transaction(function () use ($data, $type, $expDays, $actorId) {
            $rec = DisciplinaryRecord::create([
                'subject_user_id' => $data['subject_user_id'],
                'type_id' => $type->id,
                'leader_profile_id' => $data['leader_profile_id'] ?? null,
                'evaluation_cycle_id' => $data['evaluation_cycle_id'] ?? null,
                'status' => 'active',
                'reason' => $data['reason'] ?? null,
                'expires_at' => now()->addDays($expDays),
            ]);
            DisciplinaryHistory::create([
                'record_id' => $rec->id,
                'old_status' => null,
                'new_status' => 'active',
                'actor_id' => $actorId,
                'reason' => $data['reason'] ?? null,
                'created_at' => now(),
            ]);
            return $rec;
        });
    }

    public function transition(DisciplinaryRecord $rec, string $newStatus, ?int $actorId, ?string $reason = null): DisciplinaryRecord
    {
        $allowed = self::ALLOWED[$rec->status] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
            throw new \DomainException("invalid transition {$rec->status} -> $newStatus");
        }
        return DB::transaction(function () use ($rec, $newStatus, $actorId, $reason) {
            $old = $rec->status;
            $rec->status = $newStatus;
            $rec->save();
            DisciplinaryHistory::create([
                'record_id' => $rec->id,
                'old_status' => $old,
                'new_status' => $newStatus,
                'actor_id' => $actorId,
                'reason' => $reason,
                'created_at' => now(),
            ]);
            return $rec;
        });
    }

    public function expireDue(): int
    {
        $count = 0;
        DisciplinaryRecord::where('status', 'active')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(200, function ($chunk) use (&$count) {
                foreach ($chunk as $rec) {
                    $this->transition($rec, 'expired', null, 'auto-expiration');
                    $count++;
                }
            });
        return $count;
    }
}
