<?php

declare(strict_types=1);

namespace App\DTOs\Gate;

final readonly class DownloadManifestData
{
    public function __construct(
        public int $eventId,
        public int $staffUserId,
        #[\SensitiveParameter]
        public string $plainDeviceToken,
        public bool $forceRefresh,
    ) {
    }
}
