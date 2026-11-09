<?php
// database/factories/VenueFactory.php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venue>
 */
final class VenueFactory extends Factory
{
    protected $model = Venue::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_user_id' => User::factory()->state(['role' => UserRole::VenueOwner]),
            'name' => fake()->company() . ' Hall',
            'city' => 'Damascus',
            'total_capacity' => 500,
        ];
    }
}
