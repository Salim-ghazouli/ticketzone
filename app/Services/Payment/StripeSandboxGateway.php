<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\DTOs\Payment\StripePaymentIntentData;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\Order;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Http;

final readonly class StripeSandboxGateway
{
    public function __construct(
        private ConfigRepository $config,
    ) {}

    public function createPaymentIntent(Order $order, string $idempotencyKey): StripePaymentIntentData
    {
        $secretKey = $this->requireSecretKey();
        $baseUrl = rtrim((string) $this->config->get('ticketzone.stripe.base_url', 'https://api.stripe.com/v1'), '/');
        $currency = strtolower((string) $this->config->get('ticketzone.stripe.sandbox_currency', 'usd'));
        $amountInMinorUnits = $this->toMinorUnits((string) $order->total_amount, $order->currency, $currency);

        $response = Http::withBasicAuth($secretKey, '')
            ->asForm()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->timeout(15)
            ->post("{$baseUrl}/payment_intents", [
                'amount' => $amountInMinorUnits,
                'currency' => $currency,
                'automatic_payment_methods[enabled]' => 'true',
                'metadata[order_id]' => (string) $order->id,
                'metadata[event_id]' => (string) $order->event_id,
                'metadata[buyer_user_id]' => (string) $order->buyer_user_id,
                'metadata[original_currency]' => $order->currency,
                'metadata[original_amount]' => (string) $order->total_amount,
            ]);

        if (! $response->successful()) {
            throw BusinessRuleViolationException::withCode(
                'STRIPE_GATEWAY_ERROR',
                'Failed to initialize Stripe payment intent.',
                ['stripe_status' => $response->status()],
            );
        }

        /** @var array{id?: string, client_secret?: string} $body */
        $body = $response->json() ?? [];

        if (empty($body['id']) || empty($body['client_secret'])) {
            throw BusinessRuleViolationException::withCode(
                'STRIPE_GATEWAY_ERROR',
                'Stripe returned an incomplete payment intent response.',
            );
        }

        return new StripePaymentIntentData(
            paymentIntentId: (string) $body['id'],
            clientSecret: (string) $body['client_secret'],
        );
    }

    public function retrieveClientSecret(string $paymentIntentId): ?string
    {
        $secretKey = $this->requireSecretKey();
        $baseUrl = rtrim((string) $this->config->get('ticketzone.stripe.base_url', 'https://api.stripe.com/v1'), '/');

        $response = Http::withBasicAuth($secretKey, '')
            ->timeout(10)
            ->get("{$baseUrl}/payment_intents/{$paymentIntentId}");

        if (! $response->successful()) {
            return null;
        }

        $secret = $response->json('client_secret');

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /**
     * Verifies Stripe's `Stripe-Signature: t=...,v1=...` header using HMAC-SHA256.
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signatureHeader): bool
    {
        $webhookSecret = (string) $this->config->get('ticketzone.stripe.webhook_secret', '');

        if ($webhookSecret === '' || $signatureHeader === null || trim($signatureHeader) === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't') {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1') {
                $signatures[] = $pair[1];
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        $tolerance = (int) $this->config->get('ticketzone.stripe.webhook_tolerance_seconds', 300);
        if (abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawPayload}", $webhookSecret);

        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private function requireSecretKey(): string
    {
        $secretKey = (string) $this->config->get('ticketzone.stripe.secret_key', '');

        if ($secretKey === '') {
            throw BusinessRuleViolationException::withCode(
                'STRIPE_MISCONFIGURED',
                'Stripe secret key is not configured.',
            );
        }

        return $secretKey;
    }

    private function toMinorUnits(string $amount, string $orderCurrency, string $stripeCurrency): int
    {
        /** @var numeric-string $numericAmount */
        $numericAmount = $amount;

        if (strtolower($orderCurrency) === 'syp' && $stripeCurrency === 'usd') {
            /** @var numeric-string $rate */
            $rate = (string) $this->config->get('ticketzone.stripe.syp_to_usd_rate', '15000');
            $usdAmount = bcdiv($numericAmount, $rate, 4);
            $cents = (int) bcmul($usdAmount, '100', 0);

            // Stripe enforces a minimum charge of $0.50 USD (50 cents)
            return max(50, $cents);
        }

        return max(50, (int) bcmul($numericAmount, '100', 0));
    }
}
