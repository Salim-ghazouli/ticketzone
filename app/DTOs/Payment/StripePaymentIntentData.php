<?php

declare(strict_types=1);

namespace App\DTOs\Payment;

final readonly class StripePaymentIntentData
{
    public function __construct(
        public string $paymentIntentId,
        public string $clientSecret,
    ) {}
}
