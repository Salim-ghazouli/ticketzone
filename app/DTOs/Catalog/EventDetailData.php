<?php
// app/DTOs/Catalog/EventDetailData.php

declare(strict_types=1);

namespace App\DTOs\Catalog;

use App\Models\Event;

final readonly class EventDetailData
{
    /**
     * @param array<int, int> $availableSeatsByTier
     */
    public function __construct(
        public Event $event,
        public array $availableSeatsByTier,
    ) {}
}
