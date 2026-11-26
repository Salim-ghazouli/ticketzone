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

    public function expirePendingOrdersBatch(CarbonImmutable $now, int $limit): int;
}
