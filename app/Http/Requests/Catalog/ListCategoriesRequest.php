<?php
// app/Http/Requests/Catalog/ListCategoriesRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ListCategoriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return Gate::forUser($viewer)->allows('viewAny', Category::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        $maxPerPage = (int) config('ticketzone.catalog.max_per_page', 50);

        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . $maxPerPage],
        ];
    }

    public function perPage(): int
    {
        /** @var array{per_page?: int|string} $validated */
        $validated = $this->validated();

        return isset($validated['per_page'])
            ? (int) $validated['per_page']
            : (int) config('ticketzone.catalog.default_per_page', 15);
    }
}
