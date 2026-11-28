<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payment;

use App\Http\Resources\Payment\OrderHistoryResource;
use App\Models\User;
use App\Services\Payment\GetCustomerOrderService;
use Illuminate\Http\Request;

final readonly class ShowCustomerOrderController
{
    public function __invoke(
        Request $request,
        int $orderId,
        GetCustomerOrderService $service,
    ): OrderHistoryResource {
        /** @var User $user */
        $user = $request->user();

        return new OrderHistoryResource($service->execute($orderId, $user));
    }
}
