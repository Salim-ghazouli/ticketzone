<?php
// app/Services/Auth/RegisterCustomerService.php

declare(strict_types=1);

namespace App\Services\Auth;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Auth\RegisterCustomerData;
use App\Enums\UserRole;
use App\Events\Auth\OtpGenerated;
use App\Exceptions\Domain\PhoneAlreadyRegisteredException;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OtpCodeRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\DB;

final readonly class RegisterCustomerService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private OtpCodeRepositoryInterface $otpCodes,
        private AuditLogRepositoryInterface $auditLogs,
        private OtpHasher $otpHasher,
        private Hasher $passwordHasher,
        private Dispatcher $events,
        private ConfigRepository $config,
    ) {}

    public function execute(RegisterCustomerData $data): User
    {
        if ($this->users->existsByPhone($data->phone)) {
            throw PhoneAlreadyRegisteredException::create();
        }

        $plainOtp = $this->otpHasher->generateNumericCode();
        $codeHash = $this->otpHasher->hash($plainOtp);
        $passwordHash = $this->passwordHasher->make($data->password);

        return DB::transaction(function () use ($data, $plainOtp, $codeHash, $passwordHash): User {
            $user = $this->persistUserAndOtp($data, $passwordHash, $codeHash);
            $this->events->dispatch(new OtpGenerated($user->id, $user->phone, $plainOtp));

            return $user;
        });
    }

    private function persistUserAndOtp(
        RegisterCustomerData $data,
        string $passwordHash,
        string $codeHash,
    ): User {
        $now = CarbonImmutable::now('UTC');
        $ttlMinutes = (int) $this->config->get('ticketzone.otp.ttl_minutes', 5);
        $user = $this->users->createUser($data->name, $data->phone, $passwordHash, UserRole::Customer);

        $this->otpCodes->createCode($user->id, $user->phone, $codeHash, $now->addMinutes($ttlMinutes), $now);
        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $user->id,
            action: 'customer_registered',
            entityType: 'users',
            entityId: (string) $user->id,
            metadata: ['role' => UserRole::Customer->value],
            ipAddress: $data->ipAddress,
        ));

        return $user;
    }
}
