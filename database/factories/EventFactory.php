<?php
// database/factories/EventFactory.php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<Event>
 */
final class EventFactory extends Factory
{
    protected $model = Event::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = CarbonImmutable::now('UTC')->addDays(14);

        return [
            'organizer_user_id' => User::factory()->state(['role' => UserRole::Organizer]),
            'venue_id' => Venue::factory(),
            'venue_layout_id' => function (array $attributes): int {
                return (int) DB::table('venue_layouts')->insertGetId([
                    'venue_id' => $attributes['venue_id'],
                    'version' => 1,
                    'schema_version' => 1,
                    'layout_schema_json' => json_encode(['stage' => 'north'], JSON_THROW_ON_ERROR),
                    'is_active' => true,
                    'created_at' => CarbonImmutable::now('UTC'),
                    'updated_at' => CarbonImmutable::now('UTC'),
                ]);
            },
            'category_id' => Category::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'starts_at' => $startsAt,
            'doors_open_at' => $startsAt->subHours(2),
            'status' => EventStatus::Published,
            'resale_allowed' => true,
            'max_resale_markup_ratio' => '1.20',
            'resale_cutoff_minutes' => 120,
            'max_holds_per_user' => 6,
            'snapshot_schema_version' => 1,
            'layout_snapshot_json' => ['stage' => 'north'],
        ];
    }

    public function draft(): self
    {
        return $this->state(static fn(): array => [
            'status' => EventStatus::Draft,
            'venue_layout_id' => null,
            'layout_snapshot_json' => null,
        ]);
    }
}
