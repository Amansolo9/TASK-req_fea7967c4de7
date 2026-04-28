<?php

namespace App\Services;

use App\Models\AuditEntry;
use App\Support\FieldMasker;

class AuditLogger
{
    public function __construct(protected FieldMasker $masker) {}

    public function record(?object $actor, string $action, string $resourceType, $resourceId, ?string $requestId, ?array $before = null, ?array $after = null): void
    {
        $beforeRedacted = $before ? $this->masker->maskArray($before) : null;
        $afterRedacted = $after ? $this->masker->maskArray($after) : null;

        AuditEntry::create([
            'actor_type' => $actor && method_exists($actor, 'isServiceAccount') && $actor->isServiceAccount() ? 'service_account' : ($actor ? 'user' : 'system'),
            'actor_id' => $actor?->getKey(),
            'action' => substr($action, 0, 96),
            'resource_type' => substr($resourceType, 0, 64),
            'resource_id' => $resourceId !== null ? substr((string) $resourceId, 0, 64) : null,
            'request_id' => $requestId,
            'before_hash' => $before ? hash('sha256', json_encode($before)) : null,
            'after_hash' => $after ? hash('sha256', json_encode($after)) : null,
            'before_redacted' => $beforeRedacted,
            'after_redacted' => $afterRedacted,
            'created_at' => now(),
        ]);
    }
}
