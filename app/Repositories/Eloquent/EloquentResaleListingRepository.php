<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\ResaleListingStatus;
use App\Models\ResaleListing;
use App\Repositories\Contracts\ResaleListingRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class EloquentResaleListingRepository implements ResaleListingRepositoryInterface
{
    public function createListing(
        string $ticketId,
        int $ticketVersionSnapshot,
        int $sellerUserId,
        string $currency,
        string $askingPrice,
        ResaleListingStatus $status,
        ?int $lockedByBuyerUserId,
        ?CarbonImmutable $lockExpiresAt,
    ): ResaleListing {
        return ResaleListing::query()->create([
            'ticket_id' => $ticketId,
            'ticket_version_snapshot' => $ticketVersionSnapshot,
            'seller_user_id' => $sellerUserId,
            'currency' => $currency,
            'asking_price' => $askingPrice,
            'status' => $status,
            'locked_by_buyer_user_id' => $lockedByBuyerUserId,
            'lock_expires_at' => $lockExpiresAt,
        ]);
    }

    public function findListingContextForUpdate(int $listingId): ?object
    {
        return DB::table('resale_listings AS rl')
            ->join('tickets AS tk', 'tk.id', '=', 'rl.ticket_id')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('events AS e', 'e.id', '=', 'tk.event_id')
            ->select([
                'rl.id AS listing_id',
                'rl.ticket_id',
                'rl.ticket_version_snapshot',
                'rl.seller_user_id',
                'rl.currency',
                'rl.asking_price',
                'rl.status AS listing_status',
                'rl.locked_by_buyer_user_id',
                'rl.lock_expires_at',
                'tk.event_id',
                'tk.event_seat_id',
                'tk.owner_user_id',
                'tk.version AS ticket_version',
                'tk.status AS ticket_status',
                'tk.assigned_gate',
                'es.tier_id',
                'e.starts_at',
                'e.resale_allowed',
                'e.resale_cutoff_minutes',
            ])
            ->where('rl.id', $listingId)
            ->lockForUpdate()
            ->first();
    }

    public function cancelActiveListingAtomically(int $listingId, int $sellerUserId, CarbonImmutable $now): bool
    {
        $affected = DB::table('resale_listings')
            ->where('id', $listingId)
            ->where('seller_user_id', $sellerUserId)
            ->where('status', ResaleListingStatus::Active->value)
            ->update([
                'status' => ResaleListingStatus::Cancelled->value,
                'locked_by_buyer_user_id' => null,
                'lock_expires_at' => null,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function lockForPurchaseAtomically(
        int $listingId,
        int $buyerUserId,
        CarbonImmutable $now,
    ): bool {
        $nowStr = $now->format('Y-m-d H:i:s');

        $affected = DB::update(
            "UPDATE resale_listings
             SET status = ?,
                 locked_by_buyer_user_id = ?,
                 lock_expires_at = ?,
                 updated_at = ?
             WHERE id = ?
               AND seller_user_id != ?
               AND (
                     status = ?
                     OR (status = ? AND (locked_by_buyer_user_id = ? OR lock_expires_at < ?))
                   )",
            [
                ResaleListingStatus::PendingSale->value,
                $buyerUserId,
                $now->addMinutes(5)->format('Y-m-d H:i:s'),
                $nowStr,
                $listingId,
                $buyerUserId,
                ResaleListingStatus::Active->value,
                ResaleListingStatus::ReservedWaitlist->value,
                $buyerUserId,
                $nowStr,
            ],
        );

        return $affected === 1;
    }

    public function markSoldAtomically(int $listingId, CarbonImmutable $now): bool
    {
        $affected = DB::table('resale_listings')
            ->where('id', $listingId)
            ->where('status', ResaleListingStatus::PendingSale->value)
            ->update([
                'status' => ResaleListingStatus::Sold->value,
                'lock_expires_at' => null,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function reserveForWaitlistUserAtomically(
        int $listingId,
        int $waitlistUserId,
        CarbonImmutable $expiresAt,
        CarbonImmutable $now,
    ): bool {
        $affected = DB::table('resale_listings')
            ->where('id', $listingId)
            ->whereIn('status', [ResaleListingStatus::Active->value, ResaleListingStatus::ReservedWaitlist->value])
            ->update([
                'status' => ResaleListingStatus::ReservedWaitlist->value,
                'locked_by_buyer_user_id' => $waitlistUserId,
                'lock_expires_at' => $expiresAt,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function releaseExpiredWaitlistReservationAtomically(int $listingId, CarbonImmutable $now): bool
    {
        $affected = DB::table('resale_listings')
            ->where('id', $listingId)
            ->where('status', ResaleListingStatus::ReservedWaitlist->value)
            ->where('lock_expires_at', '<', $now)
            ->update([
                'status' => ResaleListingStatus::Active->value,
                'locked_by_buyer_user_id' => null,
                'lock_expires_at' => null,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginatePublicActiveListings(
        int $eventId,
        ?int $tierId,
        int $perPage,
        CarbonImmutable $now,
    ): LengthAwarePaginator {
        $nowStr = $now->format('Y-m-d H:i:s');

        return DB::table('resale_listings AS rl')
            ->join('tickets AS tk', 'tk.id', '=', 'rl.ticket_id')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select([
                'rl.id AS listing_id',
                'rl.ticket_id',
                'rl.currency',
                'rl.asking_price',
                'rl.status',
                'rl.created_at',
                'es.tier_id',
                'tt.name AS tier_name',
                'es.price AS original_price',
                's.section_code',
                's.row_label',
                's.seat_number',
            ])
            ->where('tk.event_id', $eventId)
            ->where(static function ($q) use ($nowStr): void {
                $q->where('rl.status', ResaleListingStatus::Active->value)
                    ->orWhere(static function ($sub) use ($nowStr): void {
                        $sub->where('rl.status', ResaleListingStatus::ReservedWaitlist->value)
                            ->where('rl.lock_expires_at', '<', $nowStr);
                    });
            })
            ->when($tierId !== null, static fn($q) => $q->where('es.tier_id', $tierId))
            ->orderBy('rl.asking_price', 'asc')
            ->paginate($perPage);
    }
    public function paginateForSeller(int $sellerUserId, int $perPage): LengthAwarePaginator
    {
        return DB::table('resale_listings AS rl')
            ->join('tickets AS tk', 'tk.id', '=', 'rl.ticket_id')
            ->join('events AS e', 'e.id', '=', 'tk.event_id')
            ->join('event_seats AS es', 'es.id', '=', 'tk.event_seat_id')
            ->join('seats AS s', 's.id', '=', 'es.seat_id')
            ->join('event_ticket_tiers AS tt', 'tt.id', '=', 'es.tier_id')
            ->select([
                'rl.id AS listing_id',
                'rl.ticket_id',
                'rl.currency',
                'rl.asking_price',
                'rl.status',
                'rl.lock_expires_at',
                'rl.created_at',
                'e.id AS event_id',
                'e.title AS event_title',
                'e.starts_at AS event_starts_at',
                'tt.name AS tier_name',
                'es.price AS original_price',
                's.section_code',
                's.row_label',
                's.seat_number',
            ])
            ->where('rl.seller_user_id', $sellerUserId)
            ->orderByDesc('rl.created_at')
            ->paginate($perPage);
    }
}
