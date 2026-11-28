<?php

declare(strict_types=1);

namespace App\DTOs\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentVoucher;
use App\Models\Ticket;
use Illuminate\Support\Collection;

final readonly class CheckoutResultData
{
    /**
     * @param Collection<int, Ticket> $tickets
     */
    public function __construct(
        public Order $order,
        public Payment $payment,
        public ?PaymentVoucher $voucher,
        public Collection $tickets,
        public bool $wasIdempotentReplay,
        public ?string $clientSecret = null,
    ) {
    }
}
