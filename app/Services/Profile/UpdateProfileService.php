<?php
// app/Services/Profile/UpdateProfileService.php

declare(strict_types=1);

namespace App\Services\Profile;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Profile\UpdateProfileData;
use App\Exceptions\Domain\AccountSuspendedException;
use App\Exceptions\Domain\BusinessRuleViolationException;
use App\Models\User;
use App\DTOs\Profile\UserPreferencesData;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;

final readonly class UpdateProfileService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private AuditLogRepositoryInterface $auditLogs,
        private ConfigRepository $config,
    ) {}

    public function execute(UpdateProfileData $data): User
    {
        $current = $this->users->findProfileById($data->authenticatedUserId);

        if ($current === null || $current->isSuspended()) {
            throw AccountSuspendedException::create();
        }
        $currentPrefs = UserPreferencesData::fromNullableArray($current->preferences_json)?->toArray();

        $targetName = $data->name ?? $current->name;
        $targetPrefs = $data->hasPreferencesKey
            ? $data->preferences?->toArray()
            : $currentPrefs;

        if ($targetName === $current->name && $targetPrefs === $currentPrefs) {
            return $current;
        }
        $targetName = $data->name ?? $current->name;
        $targetPrefs = $data->hasPreferencesKey
            ? $data->preferences?->toArray()
            : $current->preferences_json;

        if ($targetName === $current->name && $targetPrefs === $current->preferences_json) {
            return $current;
        }

        return DB::transaction(fn(): User => $this->persistProfileChanges(
            userId: $current->id,
            name: $targetName,
            preferences: $targetPrefs,
            ipAddress: $data->ipAddress,
        ));
    }

    /**
     * @param array<string, mixed>|null $preferences
     */
    private function persistProfileChanges(
        int $userId,
        string $name,
        ?array $preferences,
        ?string $ipAddress,
    ): User {
        $now = CarbonImmutable::now('UTC');
        $schemaVersion = (int) $this->config->get('ticketzone.catalog.preferences_schema_version', 1);
        $updated = $this->users->updateProfileAtomically($userId, $name, $preferences, $schemaVersion, $now);

        if (! $updated) {
            throw BusinessRuleViolationException::withCode('PROFILE_UPDATE_CONFLICT', 'Profile could not be updated.');
        }

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $userId,
            action: 'profile_updated',
            entityType: 'users',
            entityId: (string) $userId,
            metadata: ['preferences_updated' => $preferences !== null],
            ipAddress: $ipAddress,
        ));

        /** @var User $refreshed */
        $refreshed = $this->users->findProfileById($userId);

        return $refreshed;
    }
}
