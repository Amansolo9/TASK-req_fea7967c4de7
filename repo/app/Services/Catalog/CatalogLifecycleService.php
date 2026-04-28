<?php

namespace App\Services\Catalog;

use App\Models\CatalogLifecycleHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CatalogLifecycleService
{
    private const ALLOWED = [
        'draft' => ['published', 'archived'],
        'published' => ['unpublished', 'archived'],
        'unpublished' => ['published', 'archived'],
        'archived' => [],
    ];

    public function transition(Model $resource, string $newState, ?int $actorId, string $bump = 'patch'): Model
    {
        return DB::transaction(function () use ($resource, $newState, $actorId, $bump) {
            $old = $resource->publish_state;
            $allowed = self::ALLOWED[$old] ?? [];
            if (!in_array($newState, $allowed, true)) {
                throw new \DomainException("invalid transition $old -> $newState");
            }
            $oldVer = $resource->semantic_version;
            $newVer = SemVerService::bump($oldVer, $bump);

            $resource->publish_state = $newState;
            $resource->semantic_version = $newVer;
            $resource->save();

            CatalogLifecycleHistory::create([
                'resource_type' => $this->resourceTypeOf($resource),
                'resource_id' => $resource->getKey(),
                'old_publish_state' => $old,
                'new_publish_state' => $newState,
                'old_version' => $oldVer,
                'new_version' => $newVer,
                'actor_id' => $actorId,
                'created_at' => now(),
            ]);
            return $resource;
        });
    }

    private function resourceTypeOf(Model $r): string
    {
        return strtolower(class_basename($r));
    }
}
