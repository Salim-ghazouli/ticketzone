<?php

declare(strict_types=1);

namespace App\DTOs\Resale;

final readonly class CreateResaleListingData
{
    public function __construct(
        public string $ticketId,
        public int $sellerUserId,
        public string $askingPrice,
        public ?string $ipAddress,
    ) {
    }
}
