<?php
// database/factories/EventTicketTierFactory.php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventTicketTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventTicketTier>
 */
final class EventTicketTierFactory extends Factory
{
    protected $model = EventTicketTier::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'name' => 'Standard-' . fake()->unique()->numberBetween(1, 9999),
            'currency' => 'SYP',
            'price' => '50000.00',
            'max_resale_price' => null,
            'assigned_gate' => 'Gate-A',
        ];
    }
}
