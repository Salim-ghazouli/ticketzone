<?php
// app/Services/Auth/ResendPhoneOtpService.php

declare(strict_types=1);

namespace App\Services\Auth;

use App\DTOs\Auth\ResendOtpData;
use App\Events\Auth\OtpGenerated;
use App\Repositories\Contracts\OtpCodeRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;

final readonly class ResendPhoneOtpService
{
    public function __construct(
        private UserRepositoryInterface $users,
        private OtpCodeRepositoryInterface $otpCodes,
        private OtpHasher $otpHasher,
        private Dispatcher $events,
        private ConfigRepository $config,
    ) {}

    public function execute(ResendOtpData $data): void
    {
        $user = $this->users->findByPhoneForAuth($data->phone);

        // Silent return prevents phone-enumeration attacks on unverified accounts
        if ($user === null || $user->isPhoneVerified() || $user->isSuspended()) {
            return;
        }

        $plainOtp = $this->otpHasher->generateNumericCode();
        $codeHash = $this->otpHasher->hash($plainOtp);
        $now = CarbonImmutable::now('UTC');
        $ttl = (int) $this->config->get('ticketzone.otp.ttl_minutes', 5);

        DB::transaction(function () use ($user, $plainOtp, $codeHash, $now, $ttl): void {
            $this->otpCodes->expireActiveCodesForPhone($user->phone, $now);
            $this->otpCodes->createCode($user->id, $user->phone, $codeHash, $now->addMinutes($ttl), $now);
            $this->events->dispatch(new OtpGenerated($user->id, $user->phone, $plainOtp));
        });
    }
}
