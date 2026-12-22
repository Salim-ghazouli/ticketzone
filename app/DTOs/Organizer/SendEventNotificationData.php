<?php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use App\Enums\NotificationChannel;

final readonly class SendEventNotificationData
{
    public function __construct(
        public int $eventId,
        public string $title,
        public string $body,
        public NotificationChannel $channel,
        public ?string $ipAddress,
    ) {
    }
}
