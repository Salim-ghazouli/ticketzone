<?php
// app/Repositories/Eloquent/EloquentVenueLayoutRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\Seat;
use App\Models\VenueLayout;
use App\Repositories\Contracts\VenueLayoutRepositoryInterface;
use Illuminate\Support\Collection;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class EloquentVenueLayoutRepository implements VenueLayoutRepositoryInterface
{
    public function findByIdForVenue(int $layoutId, int $venueId): ?VenueLayout
    {
        return VenueLayout::query()
            ->select(['id', 'venue_id', 'version', 'schema_version', 'layout_schema_json', 'is_active'])
            ->where('id', $layoutId)
            ->where('venue_id', $venueId)
            ->first();
    }

    /**
     * @return Collection<int, Seat>
     */
    public function getSeatsForLayout(int $layoutId): Collection
    {
        return Seat::query()
            ->select(['id', 'section_code', 'row_label', 'seat_index_in_row'])
            ->where('venue_layout_id', $layoutId)
            ->orderBy('id')
            ->get();
    }
    /** @return LengthAwarePaginator<int, Venue> */
    public function paginatePublicVenues(?string $city, ?string $search, int $perPage): LengthAwarePaginator
    {
        return Venue::query()
            ->select(['id', 'owner_user_id', 'name', 'city', 'address', 'total_capacity'])
            ->when($city !== null, static fn($q) => $q->where('city', $city))
            ->when($search !== null, static function ($q) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $q->where('name', 'LIKE', '%' . $escaped . '%');
            })
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function findVenueById(int $venueId): ?Venue
    {
        return Venue::query()
            ->select(['id', 'owner_user_id', 'name', 'city', 'address', 'total_capacity'])
            ->where('id', $venueId)
            ->first();
    }

    /** @return Collection<int, object> */
    public function listLayoutsWithSummaryForVenue(int $venueId): Collection
    {
        return DB::table('venue_layouts AS vl')
            ->leftJoin('seats AS s', 's.venue_layout_id', '=', 'vl.id')
            ->selectRaw('
            vl.id, vl.venue_id, vl.version, vl.schema_version, vl.layout_schema_json, vl.is_active, vl.created_at,
            COUNT(s.id) AS seats_count,
            GROUP_CONCAT(DISTINCT s.section_code ORDER BY s.section_code SEPARATOR ",") AS section_codes
        ')
            ->where('vl.venue_id', $venueId)
            ->groupBy('vl.id', 'vl.venue_id', 'vl.version', 'vl.schema_version', 'vl.layout_schema_json', 'vl.is_active', 'vl.created_at')
            ->orderByDesc('vl.version')
            ->get();
    }

    public function nextLayoutVersionForVenueForUpdate(int $venueId): int
    {
        $latest = VenueLayout::query()
            ->select(['version'])
            ->where('venue_id', $venueId)
            ->orderByDesc('version')
            ->lockForUpdate()
            ->first();

        return $latest !== null ? ($latest->version + 1) : 1;
    }

    public function deactivateActiveLayoutsForVenue(int $venueId, CarbonImmutable $now): void
    {
        DB::table('venue_layouts')
            ->where('venue_id', $venueId)
            ->where('is_active', true)
            ->update(['is_active' => false, 'updated_at' => $now]);
    }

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
    ): VenueLayout {
        $layout = VenueLayout::query()->create([
            'venue_id' => $venueId,
            'version' => $version,
            'schema_version' => $schemaVersion,
            'layout_schema_json' => $layoutSchema,
            'is_active' => $isActive,
        ]);

        $rowsWithLayout = array_map(
            static fn(array $row): array => ['venue_layout_id' => $layout->id, ...$row],
            $seatRows,
        );

        foreach (array_chunk($rowsWithLayout, $chunkSize) as $chunk) {
            DB::table('seats')->insert($chunk);
        }

        return $layout;
    }
    public function findLayoutByIdForUpdate(int $layoutId): ?VenueLayout
    {
        return VenueLayout::query()
            ->select(['id', 'venue_id', 'version', 'schema_version', 'layout_schema_json', 'is_active', 'created_at', 'updated_at'])
            ->where('id', $layoutId)
            ->lockForUpdate()
            ->first();
    }

    public function isLayoutUsedByAnyEvent(int $layoutId): bool
    {
        return DB::table('events')
            ->where('venue_layout_id', $layoutId)
            ->exists();
    }

    public function replaceLayoutAndSeats(
        int $layoutId,
        int $schemaVersion,
        array $layoutSchema,
        bool $isActive,
        array $seatRows,
        int $chunkSize,
        CarbonImmutable $now,
    ): VenueLayout {
        DB::table('seats')->where('venue_layout_id', $layoutId)->delete();

        DB::table('venue_layouts')
            ->where('id', $layoutId)
            ->update([
                'schema_version' => $schemaVersion,
                'layout_schema_json' => json_encode($layoutSchema, JSON_THROW_ON_ERROR),
                'is_active' => $isActive,
                'updated_at' => $now,
            ]);

        $rowsWithLayout = array_map(
            static fn(array $row): array => ['venue_layout_id' => $layoutId, ...$row],
            $seatRows,
        );

        foreach (array_chunk($rowsWithLayout, $chunkSize) as $chunk) {
            DB::table('seats')->insert($chunk);
        }

        /** @var VenueLayout $updated */
        $updated = VenueLayout::query()
            ->select(['id', 'venue_id', 'version', 'schema_version', 'layout_schema_json', 'is_active', 'created_at', 'updated_at'])
            ->where('id', $layoutId)
            ->firstOrFail();

        return $updated;
    }

    public function deleteLayoutAndSeats(int $layoutId): bool
    {
        // Delete child seats first to satisfy ON DELETE RESTRICT on seats.venue_layout_id
        DB::table('seats')->where('venue_layout_id', $layoutId)->delete();

        return DB::table('venue_layouts')->where('id', $layoutId)->delete() === 1;
    }
}
