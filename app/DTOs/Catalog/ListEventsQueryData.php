<?php
// app/DTOs/Catalog/ListEventsQueryData.php

declare(strict_types=1);

namespace App\DTOs\Catalog;

use App\Enums\EventSortOption;
use Carbon\CarbonImmutable;

final readonly class ListEventsQueryData
{
    public function __construct(
        public ?int $viewerUserId,
        public ?int $categoryId,
        public ?string $city,
        public ?string $priceMin,
        public ?string $priceMax,
        public ?CarbonImmutable $startsFrom,
        public ?CarbonImmutable $startsTo,
        public ?string $search,
        public EventSortOption $sort,
        public int $perPage,
    ) {}
}
