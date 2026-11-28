<?php

declare(strict_types=1);

namespace App\DTOs\Payment;

final readonly class ConfirmVoucherData
{
    public function __construct(
        public string $voucherCode,
        public int $agentUserId,
        public string $idempotencyKey,
        public ?string $ipAddress,
    ) {
    }
}
