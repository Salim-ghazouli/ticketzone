<?php
// app/Repositories/Eloquent/EloquentUserRepository.php (محدّث بدوال الملف الشخصي)

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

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

    private const PROFILE_COLUMNS = [
        'id',
        'name',
        'phone',
        'phone_verified_at',
        'role',
        'preferences_schema_version',
        'preferences_json',
        'status',
        'created_at',
        'updated_at',
    ];

    public function existsByPhone(string $phone): bool
    {
        return User::query()->where('phone', $phone)->exists();
    }

    public function findByPhoneForAuth(string $phone): ?User
    {
        return User::query()->select(self::AUTH_COLUMNS)->where('phone', $phone)->first();
    }

    public function findById(int $userId): ?User
    {
        return User::query()->select(self::AUTH_COLUMNS)->where('id', $userId)->first();
    }

    public function findProfileById(int $userId): ?User
    {
        return User::query()->select(self::PROFILE_COLUMNS)->where('id', $userId)->first();
    }

    public function createUser(string $name, string $phone, string $passwordHash, UserRole $role): User
    {
        return User::query()->create([
            'name' => $name,
            'phone' => $phone,
            'password_hash' => $passwordHash,
            'role' => $role,
            'status' => UserStatus::Active,
            'preferences_schema_version' => 1,
        ]);
    }

    public function updateProfileAtomically(
        int $userId,
        string $name,
        ?array $preferences,
        int $schemaVersion,
        CarbonImmutable $updatedAt,
    ): bool {
        $exists = User::query()
            ->where('id', $userId)
            ->where('status', UserStatus::Active->value)
            ->exists();

        if (! $exists) {
            return false;
        }

        $encodedPrefs = $preferences !== null
            ? json_encode($preferences, JSON_THROW_ON_ERROR)
            : null;

        User::query()
            ->where('id', $userId)
            ->where('status', UserStatus::Active->value)
            ->update([
                'name' => $name,
                'preferences_json' => $encodedPrefs,
                'preferences_schema_version' => $schemaVersion,
                'updated_at' => $updatedAt,
            ]);

        return true;
    }

    public function markPhoneVerified(int $userId, CarbonImmutable $verifiedAt): bool
    {
        $affected = User::query()
            ->where('id', $userId)
            ->whereNull('phone_verified_at')
            ->update(['phone_verified_at' => $verifiedAt, 'updated_at' => $verifiedAt]);

        return $affected === 1;
    }

    public function issueAccessToken(User $user, string $deviceName, CarbonImmutable $expiresAt): string
    {
        return $user->createToken($deviceName, ['*'], $expiresAt)->plainTextToken;
    }

    public function revokeTokenById(User $user, int $tokenId): bool
    {
        return $user->tokens()->where('id', $tokenId)->delete() === 1;
    }

    // في EloquentUserRepository.php
    public function updateRoleAtomically(int $userId, UserRole $role, CarbonImmutable $updatedAt): bool
    {
        if (! User::query()->where('id', $userId)->exists()) {
            return false;
        }

        User::query()
            ->where('id', $userId)
            ->update([
                'role' => $role->value,
                'updated_at' => $updatedAt,
            ]);

        return true;
    }
    // أضف التنفيذ في app/Repositories/Eloquent/EloquentUserRepository.php:
    public function paginateForAdmin(?string $search, ?UserRole $role, int $perPage): LengthAwarePaginator
    {
        return User::query()
            ->select(['id', 'name', 'phone', 'phone_verified_at', 'role', 'status', 'created_at'])
            ->when($role !== null, static fn($q) => $q->where('role', $role->value))
            ->when($search !== null && $search !== '', static function ($q) use ($search): void {
                $escaped = addcslashes($search, '%_\\');
                $q->where(static function ($sub) use ($escaped): void {
                    $sub->where('name', 'LIKE', '%' . $escaped . '%')
                        ->orWhere('phone', 'LIKE', '%' . $escaped . '%');
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }
}
