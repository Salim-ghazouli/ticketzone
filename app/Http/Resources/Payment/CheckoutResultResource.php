<?php

declare(strict_types=1);

namespace App\Http\Resources\Payment;

use App\DTOs\Payment\CheckoutResultData;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Enums\PaymentGatewayAdapter;

/**
 * @property CheckoutResultData $resource
 */

final class CheckoutResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    
    public function toArray(Request $request): array
    {
        return [
            'order' => [
                'order_id' => $this->resource->order->id,
                'event_id' => $this->resource->order->event_id,
                'status' => $this->resource->order->status->value,
                'currency' => $this->resource->order->currency,
                'total_amount' => (string) $this->resource->order->total_amount,
                'platform_fee' => (string) $this->resource->order->platform_fee,
                'expires_at' => $this->resource->order->expires_at->toIso8601String(),
            ],
            'payment' => [
                'payment_id' => $this->resource->payment->id,
                'gateway_adapter' => $this->resource->payment->gateway_adapter->value,
                'status' => $this->resource->payment->status->value,
                'provider_ref' => $this->resource->payment->provider_ref,
                'confirmed_at' => $this->resource->payment->confirmed_at?->toIso8601String(),
                'client_secret' => $this->resource->clientSecret,
            ],
            'voucher' => $this->resource->voucher !== null ? [
                'voucher_code' => $this->resource->voucher->voucher_code,
                'expires_at' => $this->resource->voucher->expires_at->toIso8601String(),
                'redeemed_at' => $this->resource->voucher->redeemed_at?->toIso8601String(),
            ] : null,
            'tickets' => $this->resource->tickets->map(static fn (Ticket $tk): array => [
                'ticket_id' => $tk->id,
                'event_seat_id' => $tk->event_seat_id,
                'version' => $tk->version,
                'status' => $tk->status->value,
                'assigned_gate' => $tk->assigned_gate,
                'qr_payload' => $tk->canonicalQrPayload(),
                'qr_signature' => $tk->qr_signature,
                'kid' => $tk->kid,
            ])->values(),
            
        ];
    }
}

