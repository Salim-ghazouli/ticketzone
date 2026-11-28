<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Payment\CheckoutOrderData;
use App\DTOs\Payment\CheckoutResultData;
use App\Enums\OrderStatus;
use App\Enums\PaymentGatewayAdapter;
use App\Enums\PaymentStatus;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\HoldExpiredException;
use App\Exceptions\Domain\InvalidStateTransitionException;
use App\Models\Order;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use App\Repositories\Contracts\SeatHoldRepositoryInterface;
use App\Repositories\Contracts\TicketRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CheckoutOrderService
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private PaymentRepositoryInterface $payments,
        private SeatHoldRepositoryInterface $seatHolds,
        private TicketRepositoryInterface $tickets,
        private SettleOrderPaymentService $settlement,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
        private StripeSandboxGateway $stripeGateway,
    ) {}

    public function execute(CheckoutOrderData $data): CheckoutResultData
    {
        $replay = $this->resolveIdempotentReplay($data);

        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(fn(): CheckoutResultData => $this->processCheckout($data));
    }

    private function resolveIdempotentReplay(CheckoutOrderData $data): ?CheckoutResultData
    {
        $existingPayment = $this->payments->findByIdempotencyKey($data->idempotencyKey);

        if ($existingPayment === null) {
            return null;
        }

        $order = $this->orders->findBuyerOrderDetail($existingPayment->order_id);

        if ($order === null || $order->buyer_user_id !== $data->buyerUserId || $order->id !== $data->orderId) {
            throw BusinessRuleViolationException::withCode(
                'IDEMPOTENCY_KEY_CONFLICT',
                'Idempotency key is already associated with a different payment request.',
            );
        }

        $tickets = $order->status === OrderStatus::Paid
            ? $this->tickets->getTicketsForOrder($order->id)
            : new Collection();

        return new CheckoutResultData($order, $existingPayment, $existingPayment->voucher, $tickets, true);
    }

    private function processCheckout(CheckoutOrderData $data): CheckoutResultData
    {
        $now = CarbonImmutable::now('UTC');
        $order = $this->orders->findByIdWithItemsForUpdate($data->orderId);

        if ($order === null) {
            throw BusinessRuleViolationException::withCode('ORDER_NOT_FOUND', 'Order not found.');
        }

        if ($order->buyer_user_id !== $data->buyerUserId) {
            throw new AuthorizationException('You do not own this order.');
        }

        if ($order->status !== OrderStatus::Pending) {
            throw InvalidStateTransitionException::make('orders', $order->status->value, 'checkout');
        }

        if ($order->expires_at->lessThan($now)) {
            throw HoldExpiredException::forOrder($order->id);
        }

        return match ($data->gatewayAdapter) {
            PaymentGatewayAdapter::Voucher => $this->issueVoucher($order, $data, $now),
            PaymentGatewayAdapter::Sandbox => $this->initiateSandboxPayment($order, $data, $now),
            PaymentGatewayAdapter::Mock => $this->completeMockPayment($order, $data, $now),
        };
    }

    private function completeMockPayment(Order $order, CheckoutOrderData $data, CarbonImmutable $now): CheckoutResultData
    {
        $payment = $this->payments->createPayment(
            orderId: $order->id,
            adapter: PaymentGatewayAdapter::Mock,
            currency: $order->currency,
            amount: (string) $order->total_amount,
            status: PaymentStatus::Succeeded,
            idempotencyKey: $data->idempotencyKey,
            providerRef: 'MOCK-' . strtoupper(Str::random(16)),
            confirmedAt: $now,
        );

        $tickets = $this->settlement->settlePaidOrder($order, $payment, $data->buyerUserId, $data->ipAddress, $now);
        $order->refresh();
        $payment->refresh();

        return new CheckoutResultData($order, $payment, null, $tickets, false);
    }

    private function issueVoucher(Order $order, CheckoutOrderData $data, CarbonImmutable $now): CheckoutResultData
    {
        $ttlMinutes = (int) $this->config->get('ticketzone.payment.voucher_ttl_minutes', 120);
        $voucherExpiresAt = $now->addMinutes($ttlMinutes);
        $seatIds = $order->items->pluck('event_seat_id')->map(static fn($id): int => (int) $id)->values()->all();

        $extended = $this->seatHolds->extendHoldExpirationAtomically(
            eventId: $order->event_id,
            eventSeatIds: $seatIds,
            userId: $order->buyer_user_id,
            holdToken: (string) $order->hold_token,
            newExpiresAt: $voucherExpiresAt,
            now: $now,
        );

        if ($extended !== count($seatIds) || ! $this->orders->markAwaitingVoucherAtomically($order->id, $voucherExpiresAt, $now)) {
            throw HoldExpiredException::forOrder($order->id);
        }

        $payment = $this->payments->createPayment(
            orderId: $order->id,
            adapter: PaymentGatewayAdapter::Voucher,
            currency: $order->currency,
            amount: (string) $order->total_amount,
            status: PaymentStatus::Initiated,
            idempotencyKey: $data->idempotencyKey,
            providerRef: null,
            confirmedAt: null,
        );

        $voucher = $this->payments->createVoucher($payment->id, 'TZ-' . strtoupper(Str::random(10)), $voucherExpiresAt);

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->buyerUserId,
            action: 'voucher_issued',
            entityType: 'payments',
            entityId: (string) $payment->id,
            metadata: ['order_id' => $order->id, 'voucher_code' => $voucher->voucher_code],
            ipAddress: $data->ipAddress,
        ));

        $order->refresh();

        return new CheckoutResultData($order, $payment, $voucher, new Collection(), false);
    }
    private function initiateSandboxPayment(Order $order, CheckoutOrderData $data, CarbonImmutable $now): CheckoutResultData
    {
        $intent = $this->stripeGateway->createPaymentIntent($order, $data->idempotencyKey);

        $payment = $this->payments->createPayment(
            orderId: $order->id,
            adapter: PaymentGatewayAdapter::Sandbox,
            currency: $order->currency,
            amount: (string) $order->total_amount,
            status: PaymentStatus::Initiated,
            idempotencyKey: $data->idempotencyKey,
            providerRef: $intent->paymentIntentId,
            confirmedAt: null,
        );

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $data->buyerUserId,
            action: 'stripe_payment_intent_created',
            entityType: 'payments',
            entityId: (string) $payment->id,
            metadata: ['order_id' => $order->id, 'provider_ref' => $intent->paymentIntentId],
            ipAddress: $data->ipAddress,
        ));

        return new CheckoutResultData($order, $payment, null, new Collection(), false, $intent->clientSecret);
    }
}
