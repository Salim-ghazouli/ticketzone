<?php
// app/DTOs/Organizer/OrganizerDashboardData.php

declare(strict_types=1);

namespace App\DTOs\Organizer;

use App\Models\Event;

final readonly class OrganizerDashboardData
{
    /**
     * @param array{total: int, available: int, held: int, sold: int, blocked: int} $occupancy
     * @param list<array{tier_id: int, tier_name: string, currency: string, price: string, total: int, available: int, held: int, sold: int}> $tiers
     */
    public function __construct(
        public Event $event,
        public array $occupancy,
        public string $occupancyPercent,
        public array $tiers,
        public string $currency,
        public string $grossCredits,
        public string $totalDebits,
        public string $netRevenue,
    ) {}
}
