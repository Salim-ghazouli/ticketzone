<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

final readonly class HoldSeatsData
{
    /** @var list<int> */
    public array $eventSeatIds;

    /**
     * @param list<int> $eventSeatIds
     */
    public function __construct(
        public int $eventId,
        public int $buyerUserId,
        array $eventSeatIds,
        public string $idempotencyKey,
        public ?string $ipAddress,
    ) {
        // Ascending lock ordering prevents deadlocks under multi-seat concurrency
        sort($eventSeatIds, SORT_NUMERIC);
        $this->eventSeatIds = array_values(array_unique($eventSeatIds));
    }
}
