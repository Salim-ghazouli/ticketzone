<?php

declare(strict_types=1);

namespace App\Http\Requests\Resale;

use Illuminate\Foundation\Http\FormRequest;

final class ListEventResaleListingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $max = (int) config('ticketzone.resale.max_per_page', 50);

        return [
            'tier_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . $max],
        ];
    }

    public function eventId(): int
    {
        return (int) $this->route('eventId');
    }

    public function tierId(): ?int
    {
        /** @var array{tier_id?: int|string} $v */
        $v = $this->validated();

        return isset($v['tier_id']) ? (int) $v['tier_id'] : null;
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page'])
            ? (int) $v['per_page']
            : (int) config('ticketzone.resale.default_per_page', 15);
    }
}
