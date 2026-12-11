<?php
// app/Repositories/Contracts/UserRepositoryInterface.php (محدّث بدوال الملف الشخصي)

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

    public function findProfileById(int $userId): ?User;

    public function createUser(
        string $name,
        string $phone,
        string $passwordHash,
        UserRole $role,
    ): User;

    /**
     * @param array<string, mixed>|null $preferences
     */
    public function updateProfileAtomically(
        int $userId,
        string $name,
        ?array $preferences,
        int $schemaVersion,
        CarbonImmutable $updatedAt,
    ): bool;

    public function markPhoneVerified(int $userId, CarbonImmutable $verifiedAt): bool;

    public function issueAccessToken(User $user, string $deviceName, CarbonImmutable $expiresAt): string;

    public function revokeTokenById(User $user, int $tokenId): bool;

    public function updateRoleAtomically(int $userId, UserRole $role, CarbonImmutable $updatedAt): bool;
    public function paginateForAdmin(?string $search, ?\App\Enums\UserRole $role, int $perPage): \Illuminate\Contracts\Pagination\LengthAwarePaginator;
}
