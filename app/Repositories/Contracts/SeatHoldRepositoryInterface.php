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


    // أضف هذه التواقيع في app/Repositories/Contracts/SeatHoldRepositoryInterface.php:
    /** @param list<int> $eventSeatIds */
    public function extendHoldExpirationAtomically(
        int $eventId,
        array $eventSeatIds,
        int $userId,
        string $holdToken,
        CarbonImmutable $newExpiresAt,
        CarbonImmutable $now,
    ): int;

    /** @param list<int> $eventSeatIds */
    public function markSeatsSoldAtomically(
        int $eventId,
        array $eventSeatIds,
        int $userId,
        string $holdToken,
        CarbonImmutable $now,
    ): int;

    /**
     * @param list<int> $eventSeatIds
     * @return array<int, string> Map of [event_seat_id => assigned_gate]
     */
    public function getAssignedGatesForSeats(array $eventSeatIds): array;
    /**
     * @param list<int> $eventSeatIds
     * @return Collection<int, object>
     */
    public function getHeldSeatsWithPricing(int $eventId, array $eventSeatIds): Collection;

    public function releaseExpiredSeatsBatch(CarbonImmutable $now, int $limit): int;


    /**
     * @return Collection<int, object>
     */
    public function getAvailableSeatsForTier(int $eventId, int $tierId, CarbonImmutable $now): Collection;

    /**
     * @param list<int> $eventSeatIds
     * @return Collection<int, object>
     */
    public function getSeatsInRowsForEventSeatIds(int $eventId, array $eventSeatIds): Collection;
}
