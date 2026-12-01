<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Enums\OrderType;
use App\Models\Order;
use Carbon\CarbonImmutable;

interface OrderRepositoryInterface
{
    public function findByIdempotencyKeyWithItems(string $idempotencyKey): ?Order;

    /**
     * @param list<array{event_seat_id: int, unit_price: string}> $items
     */
    public function createPendingOrderWithItems(
        int $buyerUserId,
        int $eventId,
        OrderType $orderType,
        string $currency,
        string $totalAmount,
        string $platformFee,
        string $idempotencyKey,
        string $holdToken,
        CarbonImmutable $expiresAt,
        array $items,
    ): Order;
    // أضف هذا التوقيع في app/Repositories/Contracts/OrderRepositoryInterface.php:
    public function createPaidResaleOrderWithItem(
        int $buyerUserId,
        int $eventId,
        int $eventSeatId,
        int $resaleListingId,
        string $currency,
        string $askingPrice,
        string $platformFee,
        string $idempotencyKey,
        CarbonImmutable $now,
    ): Order;
    public function findByIdWithItemsForUpdate(int $orderId): ?Order;

    public function markAwaitingVoucherAtomically(int $orderId, CarbonImmutable $newExpiresAt, CarbonImmutable $now): bool;

    public function markPaidAtomically(int $orderId, CarbonImmutable $now): bool;

    public function markRefundedOrExpiredAtomically(int $orderId, \App\Enums\OrderStatus $targetStatus, CarbonImmutable $now): bool;

    /** @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, Order> */
    public function paginateBuyerOrders(int $buyerUserId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    public function findBuyerOrderDetail(int $orderId): ?Order;
    public function expirePendingOrdersBatch(CarbonImmutable $now, int $limit): int;
}
