<?php
// tests/Unit/DTOs/UserPreferencesDataTest.php

declare(strict_types=1);

use App\DTOs\Profile\UserPreferencesData;

it('normalizes duplicate category IDs and trims city cleanly', function (): void {
    $dto = UserPreferencesData::fromNullableArray([
        'favorite_category_ids' => ['3', 1, 3],
        'preferred_city' => '  Aleppo  ',
        'max_ticket_price' => '75000.00',
    ]);

    expect($dto)->not->toBeNull()
        ->and($dto?->favoriteCategoryIds)->toBe([3, 1])
        ->and($dto?->preferredCity)->toBe('Aleppo')
        ->and($dto?->maxTicketPrice)->toBe('75000.00')
        ->and($dto?->isEmpty())->toBeFalse();
});
