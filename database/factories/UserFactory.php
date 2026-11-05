<?php
// database/factories/UserFactory.php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+9639' . fake()->unique()->numerify('########'),
            'phone_verified_at' => CarbonImmutable::now('UTC'),
            'password_hash' => Hash::make('Password123'),
            'role' => UserRole::Customer,
            'preferences_schema_version' => 1,
            'preferences_json' => null,
            'status' => UserStatus::Active,
        ];
    }

    public function unverified(): self
    {
        return $this->state(static fn(): array => [
            'phone_verified_at' => null,
        ]);
    }

    public function suspended(): self
    {
        return $this->state(static fn(): array => [
            'status' => UserStatus::Suspended,
        ]);
    }
}
