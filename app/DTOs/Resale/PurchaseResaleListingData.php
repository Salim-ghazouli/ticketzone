<?php

declare(strict_types=1);

namespace App\DTOs\Resale;

final readonly class PurchaseResaleListingData
{
    public function __construct(
        public int $listingId,
        public int $buyerUserId,
        public string $idempotencyKey,
        public ?string $ipAddress,
    ) {
    }
}
