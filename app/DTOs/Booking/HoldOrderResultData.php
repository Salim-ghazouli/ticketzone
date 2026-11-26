<?php

declare(strict_types=1);

namespace App\DTOs\Booking;

use App\Models\Order;

final readonly class HoldOrderResultData
{
    public function __construct(
        public Order $order,
        public bool $wasIdempotentReplay,
    ) {
    }
}
