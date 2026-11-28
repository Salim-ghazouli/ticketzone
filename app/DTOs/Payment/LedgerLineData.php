<?php

declare(strict_types=1);

namespace App\DTOs\Payment;

use App\Enums\LedgerDirection;

final readonly class LedgerLineData
{
    public function __construct(
        public int $accountId,
        public LedgerDirection $direction,
        public string $amount,
    ) {
    }
}
