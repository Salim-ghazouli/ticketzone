<?php
// app/DTOs/Profile/UserPreferencesData.php

declare(strict_types=1);

namespace App\DTOs\Profile;

final readonly class UserPreferencesData
{
    /**
     * @param list<int> $favoriteCategoryIds
     */
    public function __construct(
        public array $favoriteCategoryIds = [],
        public ?string $preferredCity = null,
        public ?string $maxTicketPrice = null,
    ) {}

    /**
     * @param array<string, mixed>|null $payload
     */
    public static function fromNullableArray(?array $payload): ?self
    {
        if ($payload === null) {
            return null;
        }

        $rawIds = is_array($payload['favorite_category_ids'] ?? null) ? $payload['favorite_category_ids'] : [];
        $categoryIds = array_values(array_unique(array_map('intval', $rawIds)));

        $city = isset($payload['preferred_city']) && is_string($payload['preferred_city'])
            ? trim($payload['preferred_city'])
            : null;

        $maxPrice = isset($payload['max_ticket_price']) && is_string($payload['max_ticket_price'])
            ? $payload['max_ticket_price']
            : null;

        return new self($categoryIds, $city !== '' ? $city : null, $maxPrice);
    }

    public function isEmpty(): bool
    {
        return $this->favoriteCategoryIds === []
            && $this->preferredCity === null
            && $this->maxTicketPrice === null;
    }

    /**
     * @return array{favorite_category_ids: list<int>, preferred_city: ?string, max_ticket_price: ?string}
     */
    public function toArray(): array
    {
        return [
            'favorite_category_ids' => $this->favoriteCategoryIds,
            'preferred_city' => $this->preferredCity,
            'max_ticket_price' => $this->maxTicketPrice,
        ];
    }
}
