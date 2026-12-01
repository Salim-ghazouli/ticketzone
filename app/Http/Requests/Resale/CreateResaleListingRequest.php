<?php

declare(strict_types=1);

namespace App\Http\Requests\Resale;

use App\DTOs\Resale\CreateResaleListingData;
use App\Models\ResaleListing;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class CreateResaleListingRequest extends FormRequest
{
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
            'ticket_id' => ['required', 'uuid'],
            'asking_price' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }

    public function toDto(): CreateResaleListingData
    {
        /** @var array{ticket_id: string, asking_price: string} $v */
        $v = $this->validated();
        /** @var User $user */
        $user = $this->user();

        return new CreateResaleListingData(
            ticketId: $v['ticket_id'],
            sellerUserId: (int) $user->id,
            askingPrice: $v['asking_price'],
            ipAddress: $this->ip(),
        );
    }
}
