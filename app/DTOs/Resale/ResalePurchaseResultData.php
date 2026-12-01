<?php

declare(strict_types=1);

namespace App\DTOs\Resale;

use App\Models\Order;
use App\Models\Ticket;

final readonly class ResalePurchaseResultData
{
    public function __construct(
        public Order $order,
        public Ticket $ticket,
        public bool $wasIdempotentReplay,
    ) {
    }
}
