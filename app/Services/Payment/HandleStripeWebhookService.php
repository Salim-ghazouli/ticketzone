<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\OrderStatus;
use App\Enums\PaymentGatewayAdapter;
use App\Enums\PaymentStatus;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Exceptions\Domain\HoldExpiredException;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\PaymentRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class HandleStripeWebhookService
{
    public function __construct(
        private StripeSandboxGateway $stripeGateway,
        private PaymentRepositoryInterface $payments,
        private OrderRepositoryInterface $orders,
        private SettleOrderPaymentService $settlement,
    ) {}

    public function handle(string $rawPayload, ?string $signatureHeader, ?string $ipAddress): string
    {
        if (! $this->stripeGateway->verifyWebhookSignature($rawPayload, $signatureHeader)) {
            throw BusinessRuleViolationException::withCode(
                'INVALID_WEBHOOK_SIGNATURE',
                'Invalid Stripe webhook signature.',
            );
        }

        /** @var array{type?: string, data?: array{object?: array{id?: string}}} $event */
        $event = json_decode($rawPayload, true);
        if (! is_array($event)) {
            throw BusinessRuleViolationException::withCode('INVALID_WEBHOOK_PAYLOAD', 'Malformed JSON payload.');
        }

        $type = (string) ($event['type'] ?? '');
        $providerRef = (string) ($event['data']['object']['id'] ?? '');

        if ($providerRef === '') {
            return 'ignored';
        }

        return match ($type) {
            'payment_intent.succeeded' => $this->handleSucceeded($providerRef, $ipAddress),
            'payment_intent.payment_failed' => $this->handleFailed($providerRef),
            default => 'ignored',
        };
    }

    private function handleSucceeded(string $providerRef, ?string $ipAddress): string
    {
        return DB::transaction(function () use ($providerRef, $ipAddress): string {
            $now = CarbonImmutable::now('UTC');
            $payment = $this->payments->findByProviderRef(PaymentGatewayAdapter::Sandbox, $providerRef);

            if ($payment === null) {
                return 'payment_not_found';
            }

            if ($payment->reconciled_at !== null || $payment->status === PaymentStatus::Refunded) {
                return 'already_processed';
            }

            $order = $this->orders->findByIdWithItemsForUpdate($payment->order_id);
            if ($order === null) {
                return 'order_not_found';
            }

            if ($payment->status === PaymentStatus::Initiated) {
                $this->payments->markSucceededAtomically($payment->id, $providerRef, $now);
                $payment->refresh();
            }

            if ($order->status === OrderStatus::Paid) {
                $this->payments->markReconciledAtomically($payment->id, $now);

                return 'already_paid';
            }

            try {
                $this->settlement->settlePaidOrder($order, $payment, null, $ipAddress, $now);

                return 'settled';
            } catch (HoldExpiredException) {
                $this->settlement->autoRefundExpiredPayment($order, $payment, $now);

                return 'auto_refunded';
            }
        });
    }

    private function handleFailed(string $providerRef): string
    {
        $payment = $this->payments->findByProviderRef(PaymentGatewayAdapter::Sandbox, $providerRef);

        if ($payment === null) {
            return 'payment_not_found';
        }

        $this->payments->markFailedAtomically($payment->id, CarbonImmutable::now('UTC'));

        return 'marked_failed';
    }
}

