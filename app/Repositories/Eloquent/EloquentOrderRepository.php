<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

final readonly class EloquentOrderRepository implements OrderRepositoryInterface
{
    public function findByIdempotencyKeyWithItems(string $idempotencyKey): ?Order
    {
        return Order::query()
            ->select([
                'id',
                'buyer_user_id',
                'event_id',
                'order_type',
                'status',
                'currency',
                'total_amount',
                'platform_fee',
                'idempotency_key',
                'hold_token',
                'expires_at',
                'created_at',
            ])
            ->with([
                'items' => static fn (Relation $q) => $q->select([
                    'id',
                    'order_id',
                    'event_seat_id',
                    'unit_price',
                ])->orderBy('event_seat_id'),
            ])
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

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
    ): Order {
        $now = CarbonImmutable::now('UTC');

        $order = Order::query()->create([
            'buyer_user_id' => $buyerUserId,
            'event_id' => $eventId,
            'order_type' => $orderType,
            'status' => OrderStatus::Pending,
            'currency' => $currency,
            'total_amount' => $totalAmount,
            'platform_fee' => $platformFee,
            'idempotency_key' => $idempotencyKey,
            'hold_token' => $holdToken,
            'expires_at' => $expiresAt,
        ]);

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'order_id' => $order->id,
                'event_seat_id' => $item['event_seat_id'],
                'resale_listing_id' => null,
                'recipient_user_id' => null,
                'unit_price' => $item['unit_price'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('order_items')->insert($rows);

        /** @var Order $loaded */
        $loaded = $this->findByIdempotencyKeyWithItems($idempotencyKey);

        return $loaded;
    }

    public function expirePendingOrdersBatch(CarbonImmutable $now, int $limit): int
    {
        $nowStr = $now->format('Y-m-d H:i:s');

        return DB::update(
            "UPDATE orders
             SET status = ?,
                 updated_at = ?
             WHERE status = ?
               AND expires_at < ?
             LIMIT ?",
            [
                OrderStatus::Expired->value,
                $nowStr,
                OrderStatus::Pending->value,
                $nowStr,
                $limit,
            ],
        );
    }
}
