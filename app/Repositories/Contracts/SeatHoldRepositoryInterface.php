<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface SeatHoldRepositoryInterface
{
    public function findBookableEventById(int $eventId): ?Event;

    /**
     * @return Collection<int, object>
     */
    public function getSeatMapForEvent(int $eventId): Collection;

    public function countActiveHoldsForUser(int $eventId, int $userId, CarbonImmutable $now): int;

    public function holdSeatAtomically(
        int $eventId,
        int $eventSeatId,
        int $userId,
        string $holdToken,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): bool;

    /**
     * @param list<int> $eventSeatIds
     * @return Collection<int, object>
     */
    public function getHeldSeatsWithPricing(int $eventId, array $eventSeatIds): Collection;

    public function releaseExpiredSeatsBatch(CarbonImmutable $now, int $limit): int;
}
