<?php

declare(strict_types=1);

namespace App\DTOs\Waitlist;

final readonly class JoinWaitlistData
{
    public function __construct(
        public int $eventId,
        public int $tierId,
        public int $userId,
        public ?string $ipAddress,
    ) {
    }
}
