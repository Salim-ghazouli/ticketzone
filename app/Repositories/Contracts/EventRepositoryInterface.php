<?php
// app/Repositories/Contracts/EventRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\Catalog\ListEventsQueryData;
use App\DTOs\Profile\UserPreferencesData;
use App\Models\Event;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface EventRepositoryInterface
{
    /**
     * @param array{category_match: int, city_match: int, budget_match: int} $weights
     * @return LengthAwarePaginator<int, Event>
     */
    public function paginatePublicCatalog(
        ListEventsQueryData $filter,
        ?UserPreferencesData $preferences,
        array $weights,
    ): LengthAwarePaginator;

    public function findPublicDetailById(int $eventId): ?Event;

    /**
     * @return array<int, int> Map of [tier_id => available_seats_count]
     */
    public function countAvailableSeatsByTier(int $eventId): array;
}
