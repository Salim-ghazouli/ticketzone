<?php
// app/Http/Requests/Catalog/ListEventsRequest.php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\DTOs\Catalog\ListEventsQueryData;
use App\Enums\EventSortOption;
use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ListEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return Gate::forUser($viewer)->allows('viewAny', Event::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxPerPage = (int) config('ticketzone.catalog.max_per_page', 50);

        return [
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'city' => ['sometimes', 'string', 'max:100'],
            'price_min' => ['sometimes', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'price_max' => ['sometimes', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'starts_from' => ['sometimes', 'date'],
            'starts_to' => ['sometimes', 'date', 'after_or_equal:starts_from'],
            'search' => ['sometimes', 'string', 'min:2', 'max:100'],
            'sort' => ['sometimes', 'string', Rule::enum(EventSortOption::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:' . $maxPerPage],
        ];
    }

    public function toDto(): ListEventsQueryData
    {
        /** @var array<string, string|int> $v */
        $v = $this->validated();
        /** @var User|null $viewer */
        $viewer = $this->user('sanctum');

        return new ListEventsQueryData(
            viewerUserId: $viewer !== null ? (int) $viewer->id : null,
            categoryId: isset($v['category_id']) ? (int) $v['category_id'] : null,
            city: isset($v['city']) ? trim((string) $v['city']) : null,
            priceMin: isset($v['price_min']) ? (string) $v['price_min'] : null,
            priceMax: isset($v['price_max']) ? (string) $v['price_max'] : null,
            startsFrom: isset($v['starts_from']) ? CarbonImmutable::parse((string) $v['starts_from'])->utc() : null,
            startsTo: isset($v['starts_to']) ? CarbonImmutable::parse((string) $v['starts_to'])->utc() : null,
            search: isset($v['search']) ? trim((string) $v['search']) : null,
            sort: isset($v['sort']) ? EventSortOption::from((string) $v['sort']) : EventSortOption::Recommended,
            perPage: isset($v['per_page']) ? (int) $v['per_page'] : (int) config('ticketzone.catalog.default_per_page', 15),
        );
    }
}
