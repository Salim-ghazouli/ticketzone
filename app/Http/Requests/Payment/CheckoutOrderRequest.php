<?php

declare(strict_types=1);

namespace App\Http\Requests\Payment;

use App\DTOs\Payment\CheckoutOrderData;
use App\Enums\PaymentGatewayAdapter;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CheckoutOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $headerKey = $this->header('Idempotency-Key');

        if (is_string($headerKey) && trim($headerKey) !== '') {
            $this->merge(['idempotency_key' => trim($headerKey)]);
        }
    }

    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->can('create', Order::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
            'gateway_adapter' => [
                'required',
                'string',
                Rule::in([PaymentGatewayAdapter::Mock->value, PaymentGatewayAdapter::Voucher->value, PaymentGatewayAdapter::Sandbox->value, PaymentGatewayAdapter::Stripe->value]),
            ],
        ];
    }

    public function toDto(): CheckoutOrderData
    {
        /** @var array{idempotency_key: string, gateway_adapter: string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new CheckoutOrderData(
            orderId: (int) $this->route('orderId'),
            buyerUserId: (int) $user->id,
            gatewayAdapter: PaymentGatewayAdapter::from($v['gateway_adapter']),
            idempotencyKey: $v['idempotency_key'],
            ipAddress: $this->ip(),
        );
    }
}
