<?php
// app/Exceptions/Domain/UnbalancedLedgerException.php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use Symfony\Component\HttpFoundation\Response;

final class UnbalancedLedgerException extends DomainException
{
    public static function mismatch(string $debitTotal, string $creditTotal): self
    {
        return new self(
            message: 'Double-entry ledger invariant violated: total debits must equal total credits.',
            details: ['debit_total' => $debitTotal, 'credit_total' => $creditTotal],
        );
    }

    public function httpStatus(): int
    {
        return Response::HTTP_INTERNAL_SERVER_ERROR; // 500
    }

    public function errorCode(): string
    {
        return 'LEDGER_INVARIANT_VIOLATION';
    }
}
