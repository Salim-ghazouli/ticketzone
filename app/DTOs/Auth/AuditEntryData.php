<?php
// app/DTOs/Auth/AuditEntryData.php

declare(strict_types=1);

namespace App\DTOs\Auth;

final readonly class AuditEntryData
{
    /**
     * @param array<string, scalar|null> $metadata
     */
    public function __construct(
        public ?int $actorUserId,
        public string $action,
        public string $entityType,
        public string $entityId,
        public array $metadata,
        public ?string $ipAddress,
    ) {}
}
