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
                'items' => static fn(Relation $q) => $q->select([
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
    // أضف تنفيذها في app/Repositories/Eloquent/EloquentOrderRepository.php:
    public function findByIdWithItemsForUpdate(int $orderId): ?Order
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
                'items:id,order_id,event_seat_id,recipient_user_id,unit_price',
                'event:id,organizer_user_id,title,starts_at',
            ])
            ->where('id', $orderId)
            ->lockForUpdate()
            ->first();
    }

    public function markAwaitingVoucherAtomically(int $orderId, CarbonImmutable $newExpiresAt, CarbonImmutable $now): bool
    {
        $affected = Order::query()
            ->where('id', $orderId)
            ->where('status', OrderStatus::Pending->value)
            ->where('expires_at', '>=', $now)
            ->update([
                'status' => OrderStatus::AwaitingVoucher->value,
                'expires_at' => $newExpiresAt,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function markPaidAtomically(int $orderId, CarbonImmutable $now): bool
    {
        $affected = Order::query()
            ->where('id', $orderId)
            ->whereIn('status', [OrderStatus::Pending->value, OrderStatus::AwaitingVoucher->value])
            ->update([
                'status' => OrderStatus::Paid->value,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function markRefundedOrExpiredAtomically(int $orderId, OrderStatus $targetStatus, CarbonImmutable $now): bool
    {
        $affected = Order::query()
            ->where('id', $orderId)
            ->whereIn('status', [OrderStatus::Pending->value, OrderStatus::AwaitingVoucher->value, OrderStatus::Paid->value])
            ->update([
                'status' => $targetStatus->value,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function paginateBuyerOrders(int $buyerUserId, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator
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
                'expires_at',
                'created_at',
            ])
            ->with([
                'event:id,title,starts_at',
                'items:id,order_id,event_seat_id,unit_price',
            ])
            ->where('buyer_user_id', $buyerUserId)
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    public function findBuyerOrderDetail(int $orderId): ?Order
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
                'expires_at',
                'created_at',
            ])
            ->with([
                'event:id,title,starts_at,doors_open_at',
                'items:id,order_id,event_seat_id,unit_price',
            ])
            ->where('id', $orderId)
            ->first();
    }
    // أضف التنفيذ في app/Repositories/Eloquent/EloquentOrderRepository.php:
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
    ): Order {
        $order = Order::query()->create([
            'buyer_user_id' => $buyerUserId,
            'event_id' => $eventId,
            'order_type' => OrderType::Resale,
            'status' => OrderStatus::Paid,
            'currency' => $currency,
            'total_amount' => $askingPrice,
            'platform_fee' => $platformFee,
            'idempotency_key' => $idempotencyKey,
            'hold_token' => null,
            'expires_at' => $now,
        ]);

        DB::table('order_items')->insert([
            'order_id' => $order->id,
            'event_seat_id' => $eventSeatId,
            'resale_listing_id' => $resaleListingId,
            'recipient_user_id' => null,
            'unit_price' => $askingPrice,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $order;
    }
}
