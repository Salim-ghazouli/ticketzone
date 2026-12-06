<?php

declare(strict_types=1);

namespace App\Http\Requests\Venue;

use Illuminate\Foundation\Http\FormRequest;

final class ListPublicVenuesRequest extends FormRequest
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
        return [
            'city' => ['sometimes', 'string', 'max:100'],
            'search' => ['sometimes', 'string', 'min:1', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function city(): ?string
    {
        /** @var array{city?: string} $v */
        $v = $this->validated();

        return isset($v['city']) ? trim($v['city']) : null;
    }

    public function search(): ?string
    {
        /** @var array{search?: string} $v */
        $v = $this->validated();

        return isset($v['search']) ? trim($v['search']) : null;
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $v */
        $v = $this->validated();

        return isset($v['per_page']) ? (int) $v['per_page'] : 15;
    }
}
