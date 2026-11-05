<?php
// app/Repositories/Eloquent/EloquentUserRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;

final readonly class EloquentUserRepository implements UserRepositoryInterface
{
    private const AUTH_COLUMNS = [
        'id',
        'name',
        'phone',
        'phone_verified_at',
        'password_hash',
        'role',
        'status',
        'created_at',
    ];

    public function existsByPhone(string $phone): bool
    {
        return User::query()->where('phone', $phone)->exists();
    }

    public function findByPhoneForAuth(string $phone): ?User
    {
        return User::query()
            ->select(self::AUTH_COLUMNS)
            ->where('phone', $phone)
            ->first();
    }

    public function findById(int $userId): ?User
    {
        return User::query()
            ->select(self::AUTH_COLUMNS)
            ->where('id', $userId)
            ->first();
    }

    public function createUser(
        string $name,
        string $phone,
        string $passwordHash,
        UserRole $role,
    ): User {
        return User::query()->create([
            'name' => $name,
            'phone' => $phone,
            'password_hash' => $passwordHash,
            'role' => $role,
            'status' => UserStatus::Active,
            'preferences_schema_version' => 1,
        ]);
    }

    public function markPhoneVerified(int $userId, CarbonImmutable $verifiedAt): bool
    {
        $affected = User::query()
            ->where('id', $userId)
            ->whereNull('phone_verified_at')
            ->update([
                'phone_verified_at' => $verifiedAt,
                'updated_at' => $verifiedAt,
            ]);

        return $affected === 1;
    }

    public function issueAccessToken(User $user, string $deviceName, CarbonImmutable $expiresAt): string
    {
        return $user->createToken($deviceName, ['*'], $expiresAt)->plainTextToken;
    }

    public function revokeTokenById(User $user, int $tokenId): bool
    {
        $deleted = $user->tokens()->where('id', $tokenId)->delete();

        return $deleted === 1;
    }
}
