<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListCustomerOrdersService
{
    public function __construct(
        private OrderRepositoryInterface $orders,
    ) {
    }

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    public function execute(int $buyerUserId, int $perPage): LengthAwarePaginator
    {
        return $this->orders->paginateBuyerOrders($buyerUserId, $perPage);
    }
}
