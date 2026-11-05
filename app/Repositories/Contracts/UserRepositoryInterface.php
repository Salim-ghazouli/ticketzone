<?php
// app/Repositories/Contracts/UserRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;

interface UserRepositoryInterface
{
    public function existsByPhone(string $phone): bool;

    public function findByPhoneForAuth(string $phone): ?User;

    public function findById(int $userId): ?User;

    public function createUser(
        string $name,
        string $phone,
        string $passwordHash,
        UserRole $role,
    ): User;

    public function markPhoneVerified(int $userId, CarbonImmutable $verifiedAt): bool;

    public function issueAccessToken(User $user, string $deviceName, CarbonImmutable $expiresAt): string;

    public function revokeTokenById(User $user, int $tokenId): bool;
}
