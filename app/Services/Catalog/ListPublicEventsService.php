<?php
// app/Services/Catalog/ListPublicEventsService.php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\DTOs\Catalog\ListEventsQueryData;
use App\DTOs\Profile\UserPreferencesData;
use App\Enums\EventSortOption;
use App\Models\Event;
use App\Repositories\Contracts\EventRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ListPublicEventsService
{
    public function __construct(
        private EventRepositoryInterface $events,
        private UserRepositoryInterface $users,
        private ConfigRepository $config,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Event>
     */
    public function execute(ListEventsQueryData $filter): LengthAwarePaginator
    {
        $preferences = $this->resolveViewerPreferences($filter);

        /** @var array{category_match: int, city_match: int, budget_match: int} $weights */
        $weights = $this->config->get('ticketzone.catalog.ranking_weights', [
            'category_match' => 40,
            'city_match' => 30,
            'budget_match' => 20,
        ]);

        return $this->events->paginatePublicCatalog($filter, $preferences, $weights);
    }

    private function resolveViewerPreferences(ListEventsQueryData $filter): ?UserPreferencesData
    {
        if ($filter->sort !== EventSortOption::Recommended || $filter->viewerUserId === null) {
            return null;
        }

        $viewer = $this->users->findProfileById($filter->viewerUserId);

        if ($viewer === null || $viewer->isSuspended()) {
            return null;
        }

        return UserPreferencesData::fromNullableArray($viewer->preferences_json);
    }
}
