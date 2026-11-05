<?php
// app/Repositories/Eloquent/EloquentOtpCodeRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\OtpCode;
use App\Repositories\Contracts\OtpCodeRepositoryInterface;
use Carbon\CarbonImmutable;

final readonly class EloquentOtpCodeRepository implements OtpCodeRepositoryInterface
{
    private const OTP_COLUMNS = [
        'id',
        'user_id',
        'phone',
        'code_hash',
        'attempts',
        'expires_at',
        'verified_at',
    ];

    public function createCode(
        int $userId,
        string $phone,
        string $codeHash,
        CarbonImmutable $expiresAt,
        CarbonImmutable $createdAt,
    ): OtpCode {
        return OtpCode::query()->create([
            'user_id' => $userId,
            'phone' => $phone,
            'code_hash' => $codeHash,
            'attempts' => 0,
            'expires_at' => $expiresAt,
            'created_at' => $createdAt,
        ]);
    }

    public function findLatestUnverifiedByPhone(string $phone): ?OtpCode
    {
        return OtpCode::query()
            ->select(self::OTP_COLUMNS)
            ->where('phone', $phone)
            ->whereNull('verified_at')
            ->orderByDesc('id')
            ->first();
    }

    public function incrementAttemptsAtomically(int $otpId, int $maxAttempts): bool
    {
        $affected = OtpCode::query()
            ->where('id', $otpId)
            ->whereNull('verified_at')
            ->where('attempts', '<', $maxAttempts)
            ->increment('attempts');

        return $affected === 1;
    }

    public function markVerifiedAtomically(
        int $otpId,
        int $maxAttempts,
        CarbonImmutable $now,
    ): bool {
        $affected = OtpCode::query()
            ->where('id', $otpId)
            ->whereNull('verified_at')
            ->where('attempts', '<', $maxAttempts)
            ->where('expires_at', '>=', $now)
            ->update(['verified_at' => $now]);

        return $affected === 1;
    }

    public function expireActiveCodesForPhone(string $phone, CarbonImmutable $now): int
    {
        return OtpCode::query()
            ->where('phone', $phone)
            ->whereNull('verified_at')
            ->where('expires_at', '>', $now)
            ->update(['expires_at' => $now->subSecond()]);
    }
}
