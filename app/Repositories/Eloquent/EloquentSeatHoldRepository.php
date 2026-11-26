<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\EventSeatStatus;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class EloquentSeatHoldRepository implements SeatHoldRepositoryInterface
{
    public function findBookableEventById(int $eventId): ?Event
    {
        return Event::query()
            ->select([
                'id',
                'title',
                'status',
                'starts_at',
                'doors_open_at',
                'max_holds_per_user',
                'snapshot_schema_version',
                'layout_snapshot_json',
            ])
            ->where('id', $eventId)
            ->whereIn('status', EventStatus::publiclyVisibleValues())
            ->first();
    }

    /**
     * @return Collection<int, object>
     */
    public function getSeatMapForEvent(int $eventId): Collection
    {
        return DB::table('event_seats AS es')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select([
                'es.id AS event_seat_id',
                'es.tier_id',
                'tt.name AS tier_name',
                'tt.currency',
                'es.price',
                's.section_code',
                'es.row_label',
                'es.seat_index_in_row',
                's.seat_number',
                's.x_coord',
                's.y_coord',
                'es.status',
                'es.held_by_user_id',
                'es.hold_expires_at',
                'es.version',
            ])
            ->where('es.event_id', $eventId)
            ->orderBy('s.section_code')
            ->orderBy('es.row_label')
            ->orderBy('es.seat_index_in_row')
            ->get();
    }

    public function countActiveHoldsForUser(int $eventId, int $userId, CarbonImmutable $now): int
    {
        return DB::table('event_seats')
            ->where('event_id', $eventId)
            ->where('status', EventSeatStatus::Held->value)
            ->where('held_by_user_id', $userId)
            ->where('hold_expires_at', '>=', $now)
            ->count();
    }

    public function holdSeatAtomically(
        int $eventId,
        int $eventSeatId,
        int $userId,
        string $holdToken,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): bool {
        // Atomic conditional UPDATE prevents double-booking without SELECT FOR UPDATE gap locks
        $affected = DB::update(
            "UPDATE event_seats
             SET status = ?,
                 held_by_user_id = ?,
                 hold_token = ?,
                 hold_expires_at = ?,
                 version = version + 1,
                 updated_at = ?
             WHERE id = ?
               AND event_id = ?
               AND (
                     status = ?
                     OR (status = ? AND hold_expires_at < ?)
                   )",
            [
                EventSeatStatus::Held->value,
                $userId,
                $holdToken,
                $expiresAt->format('Y-m-d H:i:s'),
                $now->format('Y-m-d H:i:s'),
                $eventSeatId,
                $eventId,
                EventSeatStatus::Available->value,
                EventSeatStatus::Held->value,
                $now->format('Y-m-d H:i:s'),
            ],
        );

        return $affected === 1;
    }

    /**
     * @param list<int> $eventSeatIds
     * @return Collection<int, object>
     */
    public function getHeldSeatsWithPricing(int $eventId, array $eventSeatIds): Collection
    {
        return DB::table('event_seats AS es')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select(['es.id', 'es.price', 'tt.currency'])
            ->where('es.event_id', $eventId)
            ->whereIn('es.id', $eventSeatIds)
            ->orderBy('es.id')
            ->get();
    }

    public function releaseExpiredSeatsBatch(CarbonImmutable $now, int $limit): int
    {
        $nowStr = $now->format('Y-m-d H:i:s');

        // Bounded batch update resets all hold columns atomically to satisfy CHECK & Trigger rules
        return DB::update(
            "UPDATE event_seats
             SET status = ?,
                 held_by_user_id = NULL,
                 hold_token = NULL,
                 hold_expires_at = NULL,
                 version = version + 1,
                 updated_at = ?
             WHERE status = ?
               AND hold_expires_at < ?
             LIMIT ?",
            [
                EventSeatStatus::Available->value,
                $nowStr,
                EventSeatStatus::Held->value,
                $nowStr,
                $limit,
            ],
        );
    }
}
