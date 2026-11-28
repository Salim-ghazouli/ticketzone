<?php

declare(strict_types=1);

namespace App\Http\Requests\Payment;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class ListOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && ! $user->isSuspended();
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $max = (int) config('ticketzone.payment.max_orders_per_page', 50);

        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . $max],
        ];
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page'])
            ? (int) $v['per_page']
            : (int) config('ticketzone.payment.default_orders_per_page', 15);
    }
}
