<?php
// app/Services/Auth/VerifyPhoneOtpService.php

declare(strict_types=1);

namespace App\Services\Auth;

use App\DTOs\Auth\AuditEntryData;
use App\DTOs\Auth\AuthenticatedSessionData;
use App\DTOs\Auth\VerifyOtpData;
use App\Exceptions\Domain\AccountSuspendedException;
use App\Exceptions\Domain\InvalidOtpException;
use App\Models\OtpCode;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\OtpCodeRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\DB;

final readonly class VerifyPhoneOtpService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private OtpCodeRepositoryInterface $otpCodes,
        private AuditLogRepositoryInterface $auditLogs,
        private OtpHasher $otpHasher,
        private ConfigRepository $config,
    ) {}

    public function execute(VerifyOtpData $data): AuthenticatedSessionData
    {
        $now = CarbonImmutable::now('UTC');
        $maxAttempts = (int) $this->config->get('ticketzone.otp.max_attempts', 5);
        $otp = $this->validateCandidateOtp($data, $maxAttempts, $now);

        return DB::transaction(fn(): AuthenticatedSessionData => $this->completeVerification(
            otp: $otp,
            data: $data,
            maxAttempts: $maxAttempts,
            now: $now,
        ));
    }

    private function validateCandidateOtp(VerifyOtpData $data, int $maxAttempts, CarbonImmutable $now): OtpCode
    {
        $otp = $this->otpCodes->findLatestUnverifiedByPhone($data->phone);

        if ($otp === null || $otp->isExpired($now)) {
            throw InvalidOtpException::invalidOrExpired();
        }

        if ($otp->attempts >= $maxAttempts) {
            throw InvalidOtpException::maxAttemptsExceeded();
        }

        if (! $this->otpHasher->matches($otp->code_hash, $data->code)) {
            $this->otpCodes->incrementAttemptsAtomically($otp->id, $maxAttempts);
            throw InvalidOtpException::invalidOrExpired();
        }

        return $otp;
    }

    private function completeVerification(
        OtpCode $otp,
        VerifyOtpData $data,
        int $maxAttempts,
        CarbonImmutable $now,
    ): AuthenticatedSessionData {
        if (! $this->otpCodes->markVerifiedAtomically($otp->id, $maxAttempts, $now)) {
            throw InvalidOtpException::invalidOrExpired();
        }

        $user = $this->resolveVerifiedUser((int) $otp->user_id, $now);
        $expiresAt = $now->addMinutes((int) $this->config->get('ticketzone.auth.token_ttl_minutes', 43200));
        $token = $this->users->issueAccessToken($user, $data->deviceName, $expiresAt);

        $this->auditLogs->append(new AuditEntryData(
            actorUserId: $user->id,
            action: 'phone_verified',
            entityType: 'users',
            entityId: (string) $user->id,
            metadata: ['otp_id' => $otp->id],
            ipAddress: $data->ipAddress,
        ));

        return new AuthenticatedSessionData($user, $token, $expiresAt);
    }

    private function resolveVerifiedUser(int $userId, CarbonImmutable $now): User
    {
        $this->users->markPhoneVerified($userId, $now);
        $user = $this->users->findById($userId);

        if ($user === null) {
            throw InvalidOtpException::invalidOrExpired();
        }

        if ($user->isSuspended()) {
            throw AccountSuspendedException::create();
        }

        return $user;
    }
}
