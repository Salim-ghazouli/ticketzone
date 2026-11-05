<?php
// app/Repositories/Contracts/OtpCodeRepositoryInterface.php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\OtpCode;
use Carbon\CarbonImmutable;

interface OtpCodeRepositoryInterface
{
    public function createCode(
        int $userId,
        string $phone,
        string $codeHash,
        CarbonImmutable $expiresAt,
        CarbonImmutable $createdAt,
    ): OtpCode;

    public function findLatestUnverifiedByPhone(string $phone): ?OtpCode;

    public function incrementAttemptsAtomically(int $otpId, int $maxAttempts): bool;

    public function markVerifiedAtomically(
        int $otpId,
        int $maxAttempts,
        CarbonImmutable $now,
    ): bool;

    public function expireActiveCodesForPhone(string $phone, CarbonImmutable $now): int;
}
