<?php

declare(strict_types=1);

namespace App\Services\Ledger;

use App\DTOs\Payment\LedgerLineData;
use App\Enums\LedgerAccountType;
use App\Enums\LedgerDirection;
use App\Enums\LedgerOwnerType;
use App\Enums\LedgerTransactionType;
use App\Exceptions\Domain\UnbalancedLedgerException;
use App\Repositories\Contracts\LedgerRepositoryInterface;

final readonly class DoubleEntryLedgerService
{
    public function __construct(
        private LedgerRepositoryInterface $ledger,
    ) {}

    public function recordPrimarySale(
        int $orderId,
        int $paymentId,
        int $organizerUserId,
        string $currency,
        string $totalAmount,
        string $platformFee,
        string $idempotencyKey,
    ): void {
        if ($this->ledger->transactionExistsByIdempotencyKey($idempotencyKey)) {
            return;
        }

        /** @var numeric-string $total */
        $total = $totalAmount;
        /** @var numeric-string $fee */
        $fee = $platformFee;
        $organizerNet = bcsub($total, $fee, 2);

        $gatewayAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::Gateway, null, LedgerAccountType::Gateway, $currency);
        $orgAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::Organizer, $organizerUserId, LedgerAccountType::Organizer, $currency);

        $lines = [
            new LedgerLineData($gatewayAcc, LedgerDirection::Debit, $total),
        ];

        if (bccomp($organizerNet, '0.00', 2) > 0) {
            $lines[] = new LedgerLineData($orgAcc, LedgerDirection::Credit, $organizerNet);
        }

        if (bccomp($fee, '0.00', 2) > 0) {
            $revAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::System, null, LedgerAccountType::Revenue, $currency);
            $lines[] = new LedgerLineData($revAcc, LedgerDirection::Credit, $fee);
        }

        $this->assertBalanced($lines);

        $this->ledger->appendBalancedTransaction(
            orderId: $orderId,
            paymentId: $paymentId,
            refundId: null,
            txType: LedgerTransactionType::PrimarySale,
            idempotencyKey: $idempotencyKey,
            lines: $lines,
        );
    }

    public function recordExpiredHoldRefund(
        int $orderId,
        int $paymentId,
        int $refundId,
        string $currency,
        string $amount,
        string $idempotencyKey,
    ): void {
        if ($this->ledger->transactionExistsByIdempotencyKey($idempotencyKey)) {
            return;
        }

        $escrowAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::System, null, LedgerAccountType::Escrow, $currency);
        $gatewayAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::Gateway, null, LedgerAccountType::Gateway, $currency);

        $lines = [
            new LedgerLineData($escrowAcc, LedgerDirection::Debit, $amount),
            new LedgerLineData($gatewayAcc, LedgerDirection::Credit, $amount),
        ];

        $this->assertBalanced($lines);

        $this->ledger->appendBalancedTransaction(
            orderId: $orderId,
            paymentId: $paymentId,
            refundId: $refundId,
            txType: LedgerTransactionType::Refund,
            idempotencyKey: $idempotencyKey,
            lines: $lines,
        );
    }

    /**
     * @param list<LedgerLineData> $lines
     */
    private function assertBalanced(array $lines): void
    {
        $debits = '0.00';
        $credits = '0.00';

        foreach ($lines as $line) {
            /** @var numeric-string $amt */
            $amt = $line->amount;
            if (bccomp($amt, '0.00', 2) <= 0) {
                throw UnbalancedLedgerException::mismatch($debits, $credits);
            }

            if ($line->direction === LedgerDirection::Debit) {
                $debits = bcadd($debits, $amt, 2);
            } else {
                $credits = bcadd($credits, $amt, 2);
            }
        }

        if (bccomp($debits, $credits, 2) !== 0 || bccomp($debits, '0.00', 2) <= 0) {
            throw UnbalancedLedgerException::mismatch($debits, $credits);
        }
    }
    // أضف هذه الدالة في app/Services/Ledger/DoubleEntryLedgerService.php:
    public function recordResaleEscrowAndSettle(
        int $orderId,
        int $paymentId,
        int $sellerUserId,
        string $currency,
        string $askingPrice,
        string $platformFee,
    ): void {
        /** @var numeric-string $gross */
        $gross = $askingPrice;
        /** @var numeric-string $fee */
        $fee = $platformFee;
        $sellerNet = bcsub($gross, $fee, 2);

        $gatewayAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::Gateway, null, LedgerAccountType::Gateway, $currency);
        $escrowAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::System, null, LedgerAccountType::Escrow, $currency);
        $sellerAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::User, $sellerUserId, LedgerAccountType::Seller, $currency);

        // 1. Escrow Hold: Debit Gateway, Credit Escrow
        $holdKey = 'ltx-escrow-hold-' . $paymentId;
        if (! $this->ledger->transactionExistsByIdempotencyKey($holdKey)) {
            $holdLines = [
                new LedgerLineData($gatewayAcc, LedgerDirection::Debit, $gross),
                new LedgerLineData($escrowAcc, LedgerDirection::Credit, $gross),
            ];
            $this->assertBalanced($holdLines);
            $this->ledger->appendBalancedTransaction($orderId, $paymentId, null, LedgerTransactionType::EscrowHold, $holdKey, $holdLines);
        }

        // 2. Escrow Settlement: Debit Escrow, Credit Seller (net) + Credit Platform Revenue (fee)
        $settleKey = 'ltx-resale-settle-' . $paymentId;
        if (! $this->ledger->transactionExistsByIdempotencyKey($settleKey)) {
            $settleLines = [new LedgerLineData($escrowAcc, LedgerDirection::Debit, $gross)];
            if (bccomp($sellerNet, '0.00', 2) > 0) {
                $settleLines[] = new LedgerLineData($sellerAcc, LedgerDirection::Credit, $sellerNet);
            }
            if (bccomp($fee, '0.00', 2) > 0) {
                $revAcc = $this->ledger->firstOrCreateAccountId(LedgerOwnerType::System, null, LedgerAccountType::Revenue, $currency);
                $settleLines[] = new LedgerLineData($revAcc, LedgerDirection::Credit, $fee);
            }
            $this->assertBalanced($settleLines);
            $this->ledger->appendBalancedTransaction($orderId, $paymentId, null, LedgerTransactionType::ResaleSettle, $settleKey, $settleLines);
        }
    }
}
