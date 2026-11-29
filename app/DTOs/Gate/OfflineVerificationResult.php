<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

final readonly class OfflineVerificationResult
{
    public function __construct(
        public bool $accepted,
        public string $reasonCode,
    ) {
    }
}
