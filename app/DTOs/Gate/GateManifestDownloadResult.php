<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

use App\Models\GateManifest;

final readonly class GateManifestDownloadResult
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public GateManifest $manifest,
        public array $payload,
    ) {
    }
}
