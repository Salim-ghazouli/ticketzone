<?php
// app/Repositories/Eloquent/EloquentAuditLogRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\DTOs\Auth\AuditEntryData;
use App\Models\AuditLog;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use Carbon\CarbonImmutable;

final readonly class EloquentAuditLogRepository implements AuditLogRepositoryInterface
{
    public function append(AuditEntryData $entry): void
    {
        AuditLog::query()->create([
            'actor_user_id' => $entry->actorUserId,
            'action' => $entry->action,
            'entity_type' => $entry->entityType,
            'entity_id' => $entry->entityId,
            'metadata_schema_version' => 1,
            'metadata_json' => $entry->metadata,
            'ip_address' => $entry->ipAddress,
            'created_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}
