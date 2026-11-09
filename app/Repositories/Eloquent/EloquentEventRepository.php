<?php
// app/Repositories/Eloquent/EloquentEventRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\DTOs\Catalog\ListEventsQueryData;
use App\DTOs\Profile\UserPreferencesData;
use App\Enums\EventSortOption;
use App\Models\Event;
use App\Repositories\Contracts\EventRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

final readonly class EloquentEventRepository implements EventRepositoryInterface
{
    /**
     * @param array{category_match: int, city_match: int, budget_match: int} $weights
     * @return LengthAwarePaginator<int, Event>
     */
    public function paginatePublicCatalog(
        ListEventsQueryData $filter,
        ?UserPreferencesData $preferences,
        array $weights,
    ): LengthAwarePaginator {
        $query = $this->buildBaseCatalogQuery();
        $this->applyCatalogFilters($query, $filter);
        $this->applyCatalogSorting($query, $filter->sort, $preferences, $weights);

        return $query->paginate($filter->perPage);
    }

    public function findPublicDetailById(int $eventId): ?Event
    {
        return Event::query()
            ->publiclyVisible()
            ->select([
                'id',
                'venue_id',
                'category_id',
                'title',
                'description',
                'starts_at',
                'doors_open_at',
                'status',
                'resale_allowed',
                'max_resale_markup_ratio',
                'resale_cutoff_minutes',
                'max_holds_per_user',
            ])
            ->with([
                'category' => static fn(Relation $q) => $q->select(['id', 'name', 'slug']),
                'venue' => static fn(Relation $q) => $q->select(['id', 'name', 'city', 'total_capacity']),
                'ticketTiers' => static fn(Relation $q) => $q->select([
                    'id',
                    'event_id',
                    'name',
                    'currency',
                    'price',
                    'max_resale_price',
                    'assigned_gate',
                ])->orderBy('price'),
            ])
            ->where('events.id', $eventId)
            ->first();
    }

    /**
     * @return array<int, int>
     */
    public function countAvailableSeatsByTier(int $eventId): array
    {
        $rows = DB::table('event_seats')
            ->selectRaw("
                tier_id,
                SUM(CASE WHEN status = 'available' OR (status = 'held' AND hold_expires_at < UTC_TIMESTAMP()) THEN 1 ELSE 0 END) AS available_count
            ")
            ->where('event_id', $eventId)
            ->groupBy('tier_id')
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->tier_id] = (int) $row->available_count;
        }

        return $counts;
    }

    /**
     * @return Builder<Event>
     */
    private function buildBaseCatalogQuery(): Builder
    {
        $tierStats = DB::table('event_ticket_tiers')
            ->selectRaw('event_id, MIN(price) AS min_price, MAX(price) AS max_price, MIN(currency) AS currency')
            ->groupBy('event_id');

        $seatStats = DB::table('event_seats')
            ->selectRaw("
                event_id,
                SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END) AS sold_seats_count,
                SUM(CASE WHEN status = 'available' OR (status = 'held' AND hold_expires_at < UTC_TIMESTAMP()) THEN 1 ELSE 0 END) AS available_seats_count
            ")
            ->groupBy('event_id');

        return Event::query()
            ->publiclyVisible()
            ->join('venues', 'venues.id', '=', 'events.venue_id')
            ->join('categories', 'categories.id', '=', 'events.category_id')
            ->leftJoinSub($tierStats, 'tier_stats', 'tier_stats.event_id', '=', 'events.id')
            ->leftJoinSub($seatStats, 'seat_stats', 'seat_stats.event_id', '=', 'events.id')
            ->select([
                'events.id',
                'events.title',
                'events.starts_at',
                'events.doors_open_at',
                'events.status',
                'venues.name AS venue_name',
                'venues.city AS venue_city',
                'categories.id AS category_id',
                'categories.name AS category_name',
                'categories.slug AS category_slug',
                'tier_stats.min_price',
                'tier_stats.max_price',
                'tier_stats.currency',
                DB::raw('COALESCE(seat_stats.sold_seats_count, 0) AS sold_seats_count'),
                DB::raw('COALESCE(seat_stats.available_seats_count, 0) AS available_seats_count'),
            ]);
    }

    /**
     * @param Builder<Event> $query
     */
    private function applyCatalogFilters(Builder $query, ListEventsQueryData $filter): void
    {
        if ($filter->categoryId !== null) {
            $query->where('events.category_id', $filter->categoryId);
        }
        if ($filter->city !== null) {
            $query->where('venues.city', $filter->city);
        }
        if ($filter->priceMin !== null) {
            $query->where('tier_stats.max_price', '>=', $filter->priceMin);
        }
        if ($filter->priceMax !== null) {
            $query->where('tier_stats.min_price', '<=', $filter->priceMax);
        }
        if ($filter->startsFrom !== null) {
            $query->where('events.starts_at', '>=', $filter->startsFrom);
        }
        if ($filter->startsTo !== null) {
            $query->where('events.starts_at', '<=', $filter->startsTo);
        }
        if ($filter->search !== null) {
            $escaped = addcslashes($filter->search, '%_\\');
            $query->where('events.title', 'LIKE', '%' . $escaped . '%');
        }
    }

    /**
     * @param Builder<Event> $query
     * @param array{category_match: int, city_match: int, budget_match: int} $weights
     */
    private function applyCatalogSorting(
        Builder $query,
        EventSortOption $sort,
        ?UserPreferencesData $preferences,
        array $weights,
    ): void {
        match ($sort) {
            EventSortOption::StartsAtAsc => $query->orderBy('events.starts_at', 'asc'),
            EventSortOption::PriceAsc => $query->orderByRaw('tier_stats.min_price IS NULL ASC, tier_stats.min_price ASC'),
            EventSortOption::PriceDesc => $query->orderByDesc('tier_stats.max_price'),
            EventSortOption::Popular => $query->orderByDesc('sold_seats_count')->orderBy('events.starts_at', 'asc'),
            EventSortOption::Recommended => $this->applyRuleBasedRecommendationOrder($query, $preferences, $weights),
        };
    }

    /**
     * @param Builder<Event> $query
     * @param array{category_match: int, city_match: int, budget_match: int} $weights
     */
    private function applyRuleBasedRecommendationOrder(
        Builder $query,
        ?UserPreferencesData $preferences,
        array $weights,
    ): void {
        if ($preferences !== null && ! $preferences->isEmpty()) {
            [$sql, $bindings] = $this->buildRecommendationScoreSql($preferences, $weights);
            $query->orderByRaw($sql . ' DESC', $bindings);
        }

        // Cold-start & tie-breaker: most popular first, then nearest upcoming date
        $query->orderByDesc('sold_seats_count')->orderBy('events.starts_at', 'asc');
    }

    /**
     * @param array{category_match: int, city_match: int, budget_match: int} $weights
     * @return array{0: string, 1: list<int|string>}
     */
    private function buildRecommendationScoreSql(UserPreferencesData $preferences, array $weights): array
    {
        $parts = ['0'];
        $bindings = [];

        if ($preferences->favoriteCategoryIds !== []) {
            $placeholders = implode(',', array_fill(0, count($preferences->favoriteCategoryIds), '?'));
            $parts[] = "CASE WHEN events.category_id IN ({$placeholders}) THEN ? ELSE 0 END";
            array_push($bindings, ...$preferences->favoriteCategoryIds);
            $bindings[] = $weights['category_match'];
        }
        if ($preferences->preferredCity !== null) {
            $parts[] = 'CASE WHEN venues.city = ? THEN ? ELSE 0 END';
            $bindings[] = $preferences->preferredCity;
            $bindings[] = $weights['city_match'];
        }
        if ($preferences->maxTicketPrice !== null) {
            $parts[] = 'CASE WHEN tier_stats.min_price <= ? THEN ? ELSE 0 END';
            $bindings[] = $preferences->maxTicketPrice;
            $bindings[] = $weights['budget_match'];
        }

        return ['(' . implode(' + ', $parts) . ')', $bindings];
    }
}
