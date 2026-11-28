<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Enums\PaymentGatewayAdapter;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Models\Payment;
use App\Models\PaymentVoucher;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface PaymentRepositoryInterface
{
    public function markFailedAtomically(int $paymentId, CarbonImmutable $now): bool;
    
    public function findByIdempotencyKey(string $idempotencyKey): ?Payment;

    public function findByProviderRef(PaymentGatewayAdapter $adapter, string $providerRef): ?Payment;

    public function createPayment(
        int $orderId,
        PaymentGatewayAdapter $adapter,
        string $currency,
        string $amount,
        PaymentStatus $status,
        string $idempotencyKey,
        ?string $providerRef,
        ?CarbonImmutable $confirmedAt,
    ): Payment;

    public function markSucceededAtomically(
        int $paymentId,
        string $providerRef,
        CarbonImmutable $confirmedAt,
    ): bool;

    public function markReconciledAtomically(int $paymentId, CarbonImmutable $reconciledAt): bool;

    public function markRefundedAtomically(int $paymentId, CarbonImmutable $now): bool;

    public function createVoucher(
        int $paymentId,
        string $voucherCode,
        CarbonImmutable $expiresAt,
    ): PaymentVoucher;

    public function findVoucherByCodeForUpdate(string $voucherCode): ?PaymentVoucher;

    public function redeemVoucherAtomically(
        int $voucherId,
        int $agentUserId,
        CarbonImmutable $now,
    ): bool;

    public function createSucceededRefund(
        int $paymentId,
        string $currency,
        string $amount,
        RefundReason $reason,
        string $idempotencyKey,
        CarbonImmutable $now,
    ): Refund;

    /**
     * @return Collection<int, Payment>
     */
    public function findUnreconciledSucceededPayments(int $limit): Collection;
}
