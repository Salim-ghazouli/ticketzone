<?php

declare(strict_types=1);

namespace App\Http\Requests\Payment;

use App\DTOs\Payment\ConfirmVoucherData;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ConfirmVoucherRequest extends FormRequest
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

        return $user !== null
            && ! $user->isSuspended()
            && in_array($user->role, [UserRole::PaymentAgent, UserRole::Admin], true);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100'],
        ];
    }

    public function toDto(): ConfirmVoucherData
    {
        /** @var array{idempotency_key: string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new ConfirmVoucherData(
            voucherCode: strtoupper(trim((string) $this->route('voucherCode'))),
            agentUserId: (int) $user->id,
            idempotencyKey: $v['idempotency_key'],
            ipAddress: $this->ip(),
        );
    }
}
