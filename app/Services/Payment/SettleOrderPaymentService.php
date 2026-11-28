<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\DTOs\Auth\AuditEntryData;
use App\Enums\OrderStatus;
use App\Enums\RefundReason;
use App\Exceptions\Domain\HoldExpiredException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Ticket;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use App\Services\Ledger\DoubleEntryLedgerService;
use App\Services\Ticket\TicketQrSigner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final readonly class SettleOrderPaymentService
{
    public function __construct(
        private SeatHoldRepositoryInterface $seatHolds,
        private OrderRepositoryInterface $orders,
        private PaymentRepositoryInterface $payments,
        private TicketRepositoryInterface $tickets,
        private DoubleEntryLedgerService $ledgerService,
        private TicketQrSigner $signer,
        private AuditLogRepositoryInterface $auditLogs,
    ) {
    }

    /**
     * Must be invoked inside an active DB::transaction() with $order locked FOR UPDATE.
     *
     * @return Collection<int, Ticket>
     */
    public function settlePaidOrder(
        Order $order,
        Payment $payment,
        ?int $actorUserId,
        ?string $ipAddress,
        CarbonImmutable $now,
    ): Collection {
        $seatIds = $order->items->pluck('event_seat_id')->map(static fn ($id): int => (int) $id)->values()->all();
        sort($seatIds, SORT_NUMERIC);

        $soldCount = $this->seatHolds->markSeatsSoldAtomically(
            eventId: $order->event_id,
            eventSeatIds: $seatIds,
            userId: $order->buyer_user_id,
            holdToken: (string) $order->hold_token,
            now: $now,
        );

        if ($soldCount !== count($seatIds)) {
            throw HoldExpiredException::forOrder($order->id);
        }

        $this->orders->markPaidAtomically($order->id, $now);

        $this->ledgerService->recordPrimarySale(
            orderId: $order->id,
            paymentId: $payment->id,
            organizerUserId: (int) $order->event?->organizer_user_id,
            currency: $order->currency,
            totalAmount: (string) $order->total_amount,
            platformFee: (string) $order->platform_fee,
            idempotencyKey: 'ltx-primary-sale-' . $payment->id,
        );

        $this->issueSignedTickets($order, $seatIds, $now);
        $this->payments->markReconciledAtomically($payment->id, $now);

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $actorUserId,
            action: 'order_paid_and_tickets_issued',
            entityType: 'orders',
            entityId: (string) $order->id,
            metadata: ['payment_id' => $payment->id, 'tickets_count' => count($seatIds)],
            ipAddress: $ipAddress,
        ));

        return $this->tickets->getTicketsForOrder($order->id);
    }

    public function autoRefundExpiredPayment(Order $order, Payment $payment, CarbonImmutable $now): void
    {
        $refund = $this->payments->createSucceededRefund(
            paymentId: $payment->id,
            currency: $payment->currency,
            amount: (string) $payment->amount,
            reason: RefundReason::HoldExpired,
            idempotencyKey: 'refund-hold-expired-' . $payment->id,
            now: $now,
        );

        $this->ledgerService->recordExpiredHoldRefund(
            orderId: $order->id,
            paymentId: $payment->id,
            refundId: $refund->id,
            currency: $payment->currency,
            amount: (string) $payment->amount,
            idempotencyKey: 'ltx-refund-' . $refund->id,
        );

        $this->payments->markRefundedAtomically($payment->id, $now);
        $this->orders->markRefundedOrExpiredAtomically($order->id, OrderStatus::Expired, $now);

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: null,
            action: 'payment_auto_refunded_hold_expired',
            entityType: 'payments',
            entityId: (string) $payment->id,
            metadata: ['order_id' => $order->id, 'refund_id' => $refund->id],
            ipAddress: null,
        ));
    }

    /**
     * @param list<int> $seatIds
     */
    private function issueSignedTickets(Order $order, array $seatIds, CarbonImmutable $now): void
    {
        $kid = $this->signer->activeKid();
        $this->tickets->ensureActiveSigningKey($kid, $this->signer->activePublicKeyBase64());
        $gatesBySeat = $this->seatHolds->getAssignedGatesForSeats($seatIds);

        $rows = [];
        foreach ($order->items as $item) {
            $ticketId = (string) Str::uuid();
            $payload = $this->signer->buildCanonicalPayload($ticketId, 1, $order->event_id, $kid);

            $rows[] = [
                'id' => $ticketId,
                'event_id' => $order->event_id,
                'event_seat_id' => $item->event_seat_id,
                'owner_user_id' => $item->recipient_user_id ?? $order->buyer_user_id,
                'current_order_id' => $order->id,
                'assigned_gate' => $gatesBySeat[$item->event_seat_id] ?? 'Main-Gate',
                'kid' => $kid,
                'qr_signature' => $this->signer->signPayload($payload),
            ];
        }

        $this->tickets->createTicketsWithInitialHistory($rows, $now);
    }
}
