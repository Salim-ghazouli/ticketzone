<?php
// app/Repositories/Contracts/AuditLogRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\Auth\AuditEntryData;

interface AuditLogRepositoryInterface
{
    public function append(AuditEntryData $entry): void;
}
