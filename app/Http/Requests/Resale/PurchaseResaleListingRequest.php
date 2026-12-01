<?php

declare(strict_types=1);

namespace App\Http\Requests\Resale;

use App\DTOs\Resale\PurchaseResaleListingData;
use App\Models\ResaleListing;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class PurchaseResaleListingRequest extends FormRequest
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

        return $user !== null && $user->can('participate', ResaleListing::class);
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

    public function toDto(): PurchaseResaleListingData
    {
        /** @var array{idempotency_key: string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new PurchaseResaleListingData(
            listingId: (int) $this->route('listingId'),
            buyerUserId: (int) $user->id,
            idempotencyKey: $v['idempotency_key'],
            ipAddress: $this->ip(),
        );
    }
}
