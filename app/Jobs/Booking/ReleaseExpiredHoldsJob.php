<?php

declare(strict_types=1);

namespace App\Jobs\Booking;

use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

final class ReleaseExpiredHoldsJob implements ShouldQueue
{
    use Queueable;

    public function handle(
        SeatHoldRepositoryInterface $seatHolds,
        OrderRepositoryInterface $orders,
        ConfigRepository $config,
    ): void {
        $now = CarbonImmutable::now('UTC');
        $chunkSize = (int) $config->get('ticketzone.booking.expired_release_chunk_size', 200);

        $releasedSeats = 0;
        do {
            $affectedSeats = $seatHolds->releaseExpiredSeatsBatch($now, $chunkSize);
            $releasedSeats += $affectedSeats;
        } while ($affectedSeats === $chunkSize);

        $expiredOrders = 0;
        do {
            $affectedOrders = $orders->expirePendingOrdersBatch($now, $chunkSize);
            $expiredOrders += $affectedOrders;
        } while ($affectedOrders === $chunkSize);

        if ($releasedSeats > 0 || $expiredOrders > 0) {
            Log::info('Released expired holds and pending orders.', [
                'released_seats' => $releasedSeats,
                'expired_orders' => $expiredOrders,
            ]);
        }
    }
}
