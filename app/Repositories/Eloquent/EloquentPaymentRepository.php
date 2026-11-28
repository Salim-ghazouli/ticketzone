<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\PaymentGatewayAdapter;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\PaymentVoucher;
use App\Models\Refund;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final readonly class EloquentPaymentRepository implements PaymentRepositoryInterface
{
    private const PAYMENT_COLUMNS = [
        'id',
        'order_id',
        'gateway_adapter',
        'currency',
        'amount',
        'status',
        'idempotency_key',
        'provider_ref',
        'confirmed_at',
        'reconciled_at',
        'created_at',
    ];

    public function findByIdempotencyKey(string $idempotencyKey): ?Payment
    {
        return Payment::query()
            ->select(self::PAYMENT_COLUMNS)
            ->with(['voucher:id,payment_id,voucher_code,expires_at,redeemed_at'])
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    public function findByProviderRef(PaymentGatewayAdapter $adapter, string $providerRef): ?Payment
    {
        return Payment::query()
            ->select(self::PAYMENT_COLUMNS)
            ->where('gateway_adapter', $adapter->value)
            ->where('provider_ref', $providerRef)
            ->first();
    }

    public function createPayment(
        int $orderId,
        PaymentGatewayAdapter $adapter,
        string $currency,
        string $amount,
        PaymentStatus $status,
        string $idempotencyKey,
        ?string $providerRef,
        ?CarbonImmutable $confirmedAt,
    ): Payment {
        return Payment::query()->create([
            'order_id' => $orderId,
            'gateway_adapter' => $adapter,
            'currency' => $currency,
            'amount' => $amount,
            'status' => $status,
            'idempotency_key' => $idempotencyKey,
            'provider_ref' => $providerRef,
            'confirmed_at' => $confirmedAt,
            'reconciled_at' => null,
        ]);
    }

    public function markSucceededAtomically(
        int $paymentId,
        string $providerRef,
        CarbonImmutable $confirmedAt,
    ): bool {
        $affected = Payment::query()
            ->where('id', $paymentId)
            ->where('status', PaymentStatus::Initiated->value)
            ->update([
                'status' => PaymentStatus::Succeeded->value,
                'provider_ref' => $providerRef,
                'confirmed_at' => $confirmedAt,
                'updated_at' => $confirmedAt,
            ]);

        return $affected === 1;
    }

    public function markReconciledAtomically(int $paymentId, CarbonImmutable $reconciledAt): bool
    {
        $affected = Payment::query()
            ->where('id', $paymentId)
            ->whereNull('reconciled_at')
            ->update([
                'reconciled_at' => $reconciledAt,
                'updated_at' => $reconciledAt,
            ]);

        return $affected === 1;
    }

    public function markRefundedAtomically(int $paymentId, CarbonImmutable $now): bool
    {
        $affected = Payment::query()
            ->where('id', $paymentId)
            ->where('status', PaymentStatus::Succeeded->value)
            ->update([
                'status' => PaymentStatus::Refunded->value,
                'reconciled_at' => $now,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function createVoucher(
        int $paymentId,
        string $voucherCode,
        CarbonImmutable $expiresAt,
    ): PaymentVoucher {
        return PaymentVoucher::query()->create([
            'payment_id' => $paymentId,
            'voucher_code' => $voucherCode,
            'confirmed_by_agent_user_id' => null,
            'expires_at' => $expiresAt,
            'redeemed_at' => null,
        ]);
    }

    public function findVoucherByCodeForUpdate(string $voucherCode): ?PaymentVoucher
    {
        return PaymentVoucher::query()
            ->select(['id', 'payment_id', 'voucher_code', 'confirmed_by_agent_user_id', 'expires_at', 'redeemed_at'])
            ->with(['payment:id,order_id,gateway_adapter,currency,amount,status,idempotency_key,provider_ref,confirmed_at,reconciled_at'])
            ->where('voucher_code', $voucherCode)
            ->lockForUpdate()
            ->first();
    }

    public function redeemVoucherAtomically(
        int $voucherId,
        int $agentUserId,
        CarbonImmutable $now,
    ): bool {
        $affected = PaymentVoucher::query()
            ->where('id', $voucherId)
            ->whereNull('redeemed_at')
            ->where('expires_at', '>=', $now)
            ->update([
                'confirmed_by_agent_user_id' => $agentUserId,
                'redeemed_at' => $now,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function createSucceededRefund(
        int $paymentId,
        string $currency,
        string $amount,
        RefundReason $reason,
        string $idempotencyKey,
        CarbonImmutable $now,
    ): Refund {
        return Refund::query()->create([
            'payment_id' => $paymentId,
            'currency' => $currency,
            'amount' => $amount,
            'reason' => $reason,
            'status' => RefundStatus::Succeeded,
            'idempotency_key' => $idempotencyKey,
            'processed_at' => $now,
        ]);
    }

    /**
     * @return Collection<int, Payment>
     */
    public function findUnreconciledSucceededPayments(int $limit): Collection
    {
        return Payment::query()
            ->select(self::PAYMENT_COLUMNS)
            ->where('status', PaymentStatus::Succeeded->value)
            ->whereNull('reconciled_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function markFailedAtomically(int $paymentId, CarbonImmutable $now): bool
    {
        $affected = Payment::query()
            ->where('id', $paymentId)
            ->where('status', PaymentStatus::Initiated->value)
            ->update([
                'status' => PaymentStatus::Failed->value,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }
}
