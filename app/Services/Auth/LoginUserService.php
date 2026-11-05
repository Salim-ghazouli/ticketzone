<?php
// app/Services/Auth/LoginUserService.php

declare(strict_types=1);

namespace App\Services\Auth;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Auth\AuthenticatedSessionData;
use App\DTOs\Auth\LoginData;
use App\Exceptions\Domain\AccountSuspendedException;
use App\Exceptions\Domain\InvalidCredentialsException;
use App\Exceptions\Domain\PhoneNotVerifiedException;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\DB;

final readonly class LoginUserService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private AuditLogRepositoryInterface $auditLogs,
        private Hasher $passwordHasher,
        private ConfigRepository $config,
    ) {}

    public function execute(LoginData $data): AuthenticatedSessionData
    {
        $user = $this->users->findByPhoneForAuth($data->phone);

        if ($user === null || ! $this->passwordHasher->check($data->password, $user->password_hash)) {
            throw InvalidCredentialsException::create();
        }

        if ($user->isSuspended()) {
            throw AccountSuspendedException::create();
        }

        if (! $user->isPhoneVerified()) {
            throw PhoneNotVerifiedException::create();
        }

        return DB::transaction(function () use ($user, $data): AuthenticatedSessionData {
            $now = CarbonImmutable::now('UTC');
            $ttl = (int) $this->config->get('ticketzone.auth.token_ttl_minutes', 43200);
            $expiresAt = $now->addMinutes($ttl);
            $token = $this->users->issueAccessToken($user, $data->deviceName, $expiresAt);

            $this->auditLogs->append(new AuditEntryData(
                actorUserId: $user->id,
                action: 'user_logged_in',
                entityType: 'users',
                entityId: (string) $user->id,
                metadata: ['device_name' => $data->deviceName],
                ipAddress: $data->ipAddress,
            ));

            return new AuthenticatedSessionData($user, $token, $expiresAt);
        });
    }
}
