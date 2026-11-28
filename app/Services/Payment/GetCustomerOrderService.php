<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\Order;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final readonly class GetCustomerOrderService
{
    public function __construct(
        private OrderRepositoryInterface $orders,
    ) {
    }

    public function execute(int $orderId, User $viewer): Order
    {
        $order = $this->orders->findBuyerOrderDetail($orderId);

        if ($order === null) {
            throw BusinessRuleViolationException::withCode('ORDER_NOT_FOUND', 'Order not found.');
        }

        if (! Gate::forUser($viewer)->allows('view', $order)) {
            throw new AuthorizationException('You do not own this order.');
        }

        return $order;
    }
}
