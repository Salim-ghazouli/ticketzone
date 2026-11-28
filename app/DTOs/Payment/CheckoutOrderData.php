<?php

declare(strict_types=1);

namespace App\DTOs\Payment;

use App\Enums\PaymentGatewayAdapter;

final readonly class CheckoutOrderData
{
    public function __construct(
        public int $orderId,
        public int $buyerUserId,
        public PaymentGatewayAdapter $gatewayAdapter,
        public string $idempotencyKey,
        public ?string $ipAddress,
    ) {
    }
}
