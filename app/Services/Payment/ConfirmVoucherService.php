<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Payment\CheckoutResultData;
use App\DTOs\Payment\ConfirmVoucherData;
use App\Enums\OrderStatus;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\HoldExpiredException;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class ConfirmVoucherService
{
    public function __construct(
        private PaymentRepositoryInterface $payments,
        private OrderRepositoryInterface $orders,
        private TicketRepositoryInterface $tickets,
        private SettleOrderPaymentService $settlement,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    public function execute(ConfirmVoucherData $data): CheckoutResultData
    {
        return DB::transaction(function () use ($data): CheckoutResultData {
            $now = CarbonImmutable::now('UTC');
            $voucher = $this->payments->findVoucherByCodeForUpdate($data->voucherCode);

            if ($voucher === null || $voucher->payment === null) {
                throw BusinessRuleViolationException::withCode('VOUCHER_NOT_FOUND', 'Payment voucher not found.');
            }

            if ($voucher->redeemed_at !== null) {
                $order = $this->orders->findBuyerOrderDetail($voucher->payment->order_id);
                if ($order !== null && $order->status === OrderStatus::Paid) {
                    return new CheckoutResultData(
                        $order,
                        $voucher->payment,
                        $voucher,
                        $this->tickets->getTicketsForOrder($order->id),
                        true,
                    );
                }

                throw BusinessRuleViolationException::withCode('VOUCHER_ALREADY_REDEEMED', 'Voucher has already been redeemed.');
            }

            if ($voucher->expires_at->lessThan($now)) {
                throw HoldExpiredException::forOrder($voucher->payment->order_id);
            }

            $order = $this->orders->findByIdWithItemsForUpdate($voucher->payment->order_id);
            if ($order === null || $order->status !== OrderStatus::AwaitingVoucher) {
                throw HoldExpiredException::forOrder($voucher->payment->order_id);
            }

            $redeemed = $this->payments->redeemVoucherAtomically($voucher->id, $data->agentUserId, $now);
            $succeeded = $this->payments->markSucceededAtomically(
                $voucher->payment->id,
                'VOUCHER-' . $voucher->voucher_code,
                $now,
            );

            if (! $redeemed || ! $succeeded) {
                throw HoldExpiredException::forOrder($order->id);
            }

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $data->agentUserId,
                action: 'voucher_confirmed',
                entityType: 'payment_vouchers',
                entityId: (string) $voucher->id,
                metadata: ['voucher_code' => $voucher->voucher_code, 'order_id' => $order->id],
                ipAddress: $data->ipAddress,
            ));

            $tickets = $this->settlement->settlePaidOrder($order, $voucher->payment, $data->agentUserId, $data->ipAddress, $now);
            $order->refresh();
            $voucher->refresh();
            $voucher->payment->refresh();

            return new CheckoutResultData($order, $voucher->payment, $voucher, $tickets, false);
        });
    }
}
