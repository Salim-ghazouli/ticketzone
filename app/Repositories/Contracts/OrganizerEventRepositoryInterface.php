<?php
// app/Repositories/Contracts/OrganizerEventRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\Organizer\CreateEventData;
use App\DTOs\Organizer\TierDefinitionData;
use App\Models\Event;
use App\Models\EventTicketTier;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface OrganizerEventRepositoryInterface
{
    public function findEventWithTiers(int $eventId): ?Event;

    public function createDraftEvent(CreateEventData $data): Event;

    /**
     * @param list<TierDefinitionData> $tiers
     * @return Collection<int, EventTicketTier>
     */
    public function createTicketTiers(int $eventId, array $tiers): Collection;

    /**
     * @param array<string, mixed> $layoutSnapshot
     */
    public function markPublishedAtomically(
        int $eventId,
        int $organizerUserId,
        int $venueLayoutId,
        int $snapshotSchemaVersion,
        array $layoutSnapshot,
        CarbonImmutable $now,
    ): bool;

    /**
     * @param list<array<string, mixed>> $seatRows
     */
    public function bulkInsertEventSeats(array $seatRows, int $chunkSize): void;

    /**
     * @return array{total: int, available: int, held: int, sold: int, blocked: int}
     */
    public function getSeatOccupancyCounts(int $eventId): array;

    /**
     * @return list<array{tier_id: int, tier_name: string, currency: string, price: string, total: int, available: int, held: int, sold: int}>
     */
    public function getTierOccupancyBreakdown(int $eventId): array;

    /**
     * @return array{currency: string, gross_credits: string, total_debits: string}
     */
    public function getLedgerOrganizerRevenueTotals(int $eventId): array;

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginateIssuedTickets(int $eventId, int $perPage): LengthAwarePaginator;
}
