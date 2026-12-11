<?php
// app/Repositories/Contracts/VenueLayoutRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Seat;
use App\Models\VenueLayout;
use Illuminate\Support\Collection;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Models\Venue;

interface VenueLayoutRepositoryInterface
{
    public function findByIdForVenue(int $layoutId, int $venueId): ?VenueLayout;
    public function findLayoutByIdForUpdate(int $layoutId): ?VenueLayout;
    public function replaceLayoutAndSeats(
        int $layoutId,
        int $schemaVersion,
        array $layoutSchema,
        bool $isActive,
        array $seatRows,
        int $chunkSize,
        CarbonImmutable $now,
    ): VenueLayout;

    public function deleteLayoutAndSeats(int $layoutId): bool;
    public function isLayoutUsedByAnyEvent(int $layoutId): bool;
    /**
     * @return Collection<int, Seat>
     */
    public function getSeatsForLayout(int $layoutId): Collection;
    /** @return LengthAwarePaginator<int, Venue> */
    public function paginatePublicVenues(?string $city, ?string $search, int $perPage): LengthAwarePaginator;

    public function findVenueById(int $venueId): ?Venue;

    /** @return Collection<int, object> */
    public function listLayoutsWithSummaryForVenue(int $venueId): Collection;

    public function nextLayoutVersionForVenueForUpdate(int $venueId): int;

    public function deactivateActiveLayoutsForVenue(int $venueId, CarbonImmutable $now): void;

    /**
     * @param array<string, mixed> $layoutSchema
     * @param list<array<string, mixed>> $seatRows
     */
    public function createLayoutWithSeats(
        int $venueId,
        int $version,
        int $schemaVersion,
        array $layoutSchema,
        bool $isActive,
        array $seatRows,
        int $chunkSize,
    ): VenueLayout;
}
