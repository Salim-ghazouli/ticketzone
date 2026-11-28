<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\Payment\LedgerLineData;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerOwnerType;
use App\Enums\LedgerTransactionType;

interface LedgerRepositoryInterface
{
    public function firstOrCreateAccountId(
        LedgerOwnerType $ownerType,
        ?int $ownerUserId,
        LedgerAccountType $accountType,
        string $currency,
    ): int;

    public function transactionExistsByIdempotencyKey(string $idempotencyKey): bool;

    /**
     * @param list<LedgerLineData> $lines
     */
    public function appendBalancedTransaction(
        int $orderId,
        ?int $paymentId,
        ?int $refundId,
        LedgerTransactionType $txType,
        string $idempotencyKey,
        array $lines,
    ): int;
}
